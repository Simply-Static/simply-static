<?php

namespace Simply_Static;

// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once( ABSPATH . 'wp-admin/includes/admin.php' );

/**
 * Simply Static archive manager class
 */
class Archive_Creation_Job extends Background_Process {

	/**
	 * The name of the job/action
	 * @var string
	 */
	protected $action = 'archive_creation_job';

	/**
	 * The name of the task currently being processed
	 * @var string
	 */
	protected $current_task = null;

	/**
	 * An instance of the options structure containing all options for this plugin
	 * @var \Simply_Static\Options
	 */
	protected $options = null;

	/**
	 * Array containing the list of tasks to process
	 * @var array
	 */
	protected $task_list = array();

	/**
	 * Whether this process is currently executing a task.
	 *
	 * Used by shutdown_handler() to distinguish fatal errors that occur
	 * during actual background task processing from fatal errors on
	 * unrelated page loads (e.g. a broken theme template).
	 *
	 * @var bool
	 */
	protected $is_task_processing = false;

	/**
	 * Terminal notification waiting for the current queue transition to persist.
	 *
	 * @var array{result:string,message:string}|null
	 */
	protected $pending_terminal_notification = null;

	/**
	 * Performs initializion of the options structure
	 *
	 * @param string $option_key The options key name
	 */
	public function __construct() {
		$this->options = Options::instance();

		// The job may be constructed while idle and then start inline in this same
		// request. Register unconditionally; shutdown_handler() has its own strict
		// is_task_processing guard, so unrelated requests remain unaffected.
		register_shutdown_function( array( $this, 'shutdown_handler' ) );

		// Set the cron interval for the job
		add_filter( 'wp_archive_creation_job_cron_interval', array( $this, 'set_job_interval' ) );

		// The queue stores task-name scalars only. Disallow object hydration so a
		// tampered option cannot trigger PHP object-injection gadget methods.
		parent::__construct( false );

		// Marking on REST API for now.
		//add_action( $this->identifier . '_paused', [ $this, 'mark_as_paused' ] );
		//add_action( $this->identifier . '_resumed', [ $this, 'mark_as_resumed' ] );
	}

	/**
	 * Mark as Paused.
	 *
	 * @return void
	 */
	public function mark_as_paused() {
		$this->save_status_message( "Export paused.", 'pause', true );
	}

	/**
	 * Mark as resumed.
	 *
	 * @return void
	 */
	public function mark_as_resumed() {
		$this->save_status_message( "Export resumed.", 'resume', true );
	}

	/**
	 * Set the interval for the job
	 *
	 * @param int $interval The interval in seconds
	 *
	 * @return int The interval in seconds
	 */
	public function set_job_interval( $interval ) {
		return 2;    // default 5.
	}

	public function get_task_list() {
		$start_time = $this->options->get( 'archive_start_time' );
		$end_time   = $this->options->get( 'archive_end_time' );
		$snapshot   = $this->options->get( 'archive_task_list' );

		// Once an export is active, its task sequence must be immutable. Re-running
		// live filters here would allow settings/integration changes to skip or
		// replace delivery tasks halfway through an export.
		if ( null !== $start_time && null === $end_time && is_array( $snapshot ) ) {
			return array_values(
				array_filter(
					$snapshot,
					static function ( $task_name ) {
						return is_string( $task_name ) && '' !== $task_name;
					}
				)
			);
		}

		$task_list = apply_filters(
			'simplystatic.archive_creation_job.task_list',
			array(),
			$this->options->get( 'delivery_method' )
		);

		if ( ! is_array( $task_list ) ) {
			return array();
		}

		return array_values(
			array_filter(
				$task_list,
				static function ( $task_name ) {
					return is_string( $task_name ) && '' !== $task_name;
				}
			)
		);
	}

	/**
	 * Get Options instance.
	 *
	 * @return Options|null
	 */
	public function get_options() {
		return $this->options;
	}

	/**
	 * @param Options $options
	 *
	 * @return void
	 */
	public function set_options( Options $options ) {
		$this->options = $options;
	}

	/**
	 * Helper method for starting the Archive_Creation_Job
	 * @return boolean true if we were able to successfully start generating an archive
	 */
	public function start( $blog_id = 0, $type = 'export' ) {
		// Clear log before running the job.
		Util::clear_debug_log();
		$failure_notified   = false;
		$start_lock_acquired = false;

		try {
			do_action( 'ss_archive_creation_job_before_start', $blog_id, $this );
			$this->set_current_site_id( $blog_id ?: get_current_blog_id() );

			// Serialize the check/state/queue transition itself. Worker-level locks
			// alone are too late: two start requests can otherwise both see an idle
			// job and enqueue duplicate batches before either worker begins.
			if ( $this->has_active_process_lock() || false === $this->lock_process() ) {
				Util::debug_log( "Not starting; another request owns the archive start lock" );
				do_action( 'ss_archive_creation_job_already_running', $blog_id, $this );

				return false;
			}
			$start_lock_acquired = true;

			if ( $this->is_job_done() && ! $this->is_queued() && ! $this->is_paused() && ! $this->is_cancelled() ) {
				// Persist the requested type before building the task list so filters
				// can decide between export/update behavior without reading stale options.
				$this->options
					->set( 'generate_type', $type )
					->save();

				$task_list       = $this->get_task_list();
				$this->task_list = $task_list;

				Util::debug_log( "Starting a job; no job is presently running" );
				Util::debug_log( "Here's our task list: " . implode( ', ', $task_list ) );

				do_action( 'ss_archive_creation_job_before_start_queue', $blog_id, $this );

				if ( empty( $task_list ) ) {
					$this->options->set( 'archive_task_list', array() );
					$this->save_status_message(
						__( 'Unable to start export because no archive tasks were registered.', 'simply-static' ),
						'error'
					);
					$this->unlock_process();
					$start_lock_acquired = false;
					$failure_notified = true;
					do_action( 'ss_archive_creation_job_start_failed', $blog_id, $this );

					return false;
				}

				$first_task = $task_list[0];

				if ( 'update' !== $type ) {
					$archive_name = join( '-', array( Plugin::SLUG, $blog_id, time() ) );
					$this->options->set( 'archive_name', $archive_name );
				}

				$this->options
					->set( 'archive_status_messages', array() )
					->set( 'archive_page_write_error', null )
					->set( 'archive_deploy_id', function_exists( 'wp_generate_uuid4' ) ? wp_generate_uuid4() : uniqid( 'deploy_', true ) )
					->set( 'archive_start_time', Util::formatted_datetime() )
					->set( 'archive_end_time', null )
					->set( 'generate_type', $type )
					->set( 'archive_task_list', $task_list )
					->set( 'zip_batch_offset', null )
					->set( 'zip_batch_state', null )
					->set( 'zip_total_files', null )
					->set( 'zip_files', null )
					->save();

				Util::debug_log( "Pushing first task to queue: " . $first_task );

				$this->push_to_queue( $first_task )
					->save();

				if ( method_exists( $this, 'was_last_queue_save_successful' ) && ! $this->was_last_queue_save_successful() ) {
					$this->abort_failed_start(
						__( 'Unable to start the export because the background queue could not be saved.', 'simply-static' ),
						$start_lock_acquired
					);
					$start_lock_acquired = false;
					$failure_notified    = true;
					do_action( 'ss_archive_creation_job_start_failed', $blog_id, $this );

					return false;
				}

				// Release the short start gate before dispatch; the worker will acquire
				// the same process lock for queue execution.
				$this->unlock_process();
				$start_lock_acquired = false;
				$dispatch_result = $this->dispatch();
				if ( false === $dispatch_result && ! $this->is_processing() ) {
					$this->abort_failed_start(
						__( 'Unable to start the export because the background worker could not be dispatched.', 'simply-static' ),
						false
					);
					$failure_notified = true;
					do_action( 'ss_archive_creation_job_start_failed', $blog_id, $this );

					return false;
				}

				do_action( 'ss_archive_creation_job_after_start_queue', $blog_id, $this );

				return true;
			} else {
				$this->unlock_process();
				$start_lock_acquired = false;
				Util::debug_log( "Not starting; we're already in the middle of a job" );
				// looks like we're in the middle of creating an archive...
				do_action( 'ss_archive_creation_job_already_running', $blog_id, $this );

				return false;
			}
		} catch ( \Throwable $exception ) {
			if ( $start_lock_acquired ) {
				$this->unlock_process();
			}

			if ( ! $failure_notified ) {
				try {
					do_action( 'ss_archive_creation_job_start_failed', $blog_id, $this, $exception );
				} catch ( \Throwable $cleanup_exception ) {
					Util::debug_log( 'Archive start cleanup failed: ' . $cleanup_exception->getMessage() );
				}
			}

			throw $exception;
		}
	}

	/**
	 * Roll back queue and archive state after a pre-worker start failure.
	 *
	 * @param string $message             User-facing failure message.
	 * @param bool   $start_lock_acquired Whether the short start lock is held.
	 *
	 * @return void
	 */
	protected function abort_failed_start( $message, $start_lock_acquired ) {
		if ( $start_lock_acquired ) {
			$this->unlock_process();
		}

		$this->clear_scheduled_event();
		$this->delete_all();
		$this->task_list = array();
		$this->options
			->set( 'archive_end_time', Util::formatted_datetime() )
			->set( 'archive_task_list', array() )
			->save();
		$this->save_status_message( $message, 'error' );
	}

	/**
	 * Get the task object or false if doesn't exist.
	 *
	 * @param $task_name
	 *
	 * @return false|mixed
	 */
	public function get_task_object( $task_name ) {
		// convert 'an_example' to 'An_Example_Task'
		$class_name = 'Simply_Static\\' . ucwords( $task_name ) . '_Task';
		$class_name = apply_filters( 'simply_static_class_name', $class_name, $task_name );

		// this shouldn't ever happen, but just in case...
		if ( ! class_exists( $class_name ) ) {
			$this->save_status_message( "Class doesn't exist: " . $class_name, 'error' );

			return false;
		}

		return new $class_name();
	}

	/**
	 * Perform the task at hand
	 *
	 * The way Archive_Creation_Job works is by taking a task name, performing
	 * that task, and then either (a) returnning the current task name to
	 * continue processing it (e.g. fetch more urls), (b) returning the next
	 * task name if we're done with the current one, or (c) returning false if
	 * we're done with our job, which then runs complete().
	 *
	 * @param string $task_name Task name to process
	 *
	 * @return false|string       task name to process, or false if done
	 */
	protected function task( $task_name ) {
		$this->is_task_processing = true;
		$this->set_current_task( $task_name );

		Util::debug_log( "Current task: " . $task_name );

		try {
			// A failed page write makes the export incomplete even when an
			// integration ignores save()'s return value. Never retry that task or
			// proceed to delivery; leave the cancellation task free to clean up.
			if ( 'cancel' !== $task_name ) {
				$page_write_error = $this->get_page_write_error();
				if ( $page_write_error ) {
					return $this->error_occurred( $page_write_error );
				}
			}

			// Construction is part of task execution: integration constructors can
			// throw Error/TypeError just as perform() can.
			$task = $this->get_task_object( $task_name );

			if ( false === $task ) {
				$message = sprintf(
					/* translators: %s: archive task class name. */
					__( 'Unable to run archive task because its class is unavailable: %s', 'simply-static' ),
					$task_name
				);
				$this->options->set( 'archive_end_time', Util::formatted_datetime() );
				$this->save_status_message( $message, 'error' );
				$this->defer_terminal_notification( 'error', $message );

				// Let the regular cancellation task run its cleanup when available.
				// If that class is itself missing, remove the queue item to avoid an
				// endless retry loop.
				return 'cancel' === $task_name ? false : 'cancel';
			}

			if ( $this->is_paused() ) {
				return $task_name;
			}

			// Recovery requires an exclusive advisory lock. Transient-only hosts
			// keep exporting without reclaiming another worker's potentially live pages.
			if ( method_exists( $task, 'recover_interrupted_pages' ) && $this->has_exclusive_process_lock() ) {
				$task->recover_interrupted_pages();
			}

			Util::debug_log( 'Performing task: ' . $task_name );
			$started_at = microtime( true );
			$is_done    = $task->perform();
			Util::debug_log( sprintf( 'Task batch: %s took %.2f ms', $task_name, ( microtime( true ) - $started_at ) * 1000 ) );
			if ( 'cancel' !== $task_name ) {
				$page_write_error = $this->get_page_write_error();
				if ( $page_write_error ) {
					return $this->error_occurred( $page_write_error );
				}
			}

			Util::debug_log( 'Task performed: ' . (bool)$is_done );

			if ( is_wp_error( $is_done ) ) {
				Util::debug_log( "We encountered a WP_Error" );
				return $this->error_occurred( $is_done );
			}

			if ( true === $is_done ) {
				$next_task = $this->find_next_task();
				if ( null === $next_task ) {
					Util::debug_log( "This task is done and there are no more tasks, time to complete the job" );
					return false;
				}

				Util::debug_log( "We've found our next task: " . $next_task );
				// Cleanup/initialization hooks are also untrusted integration code and
				// must participate in the same terminal failure path.
				$this->task_cleanup( $next_task );
				return $next_task;
			}

			Util::debug_log( "We're not done with the " . $task_name . " task yet" );
			return $task_name;
		} catch ( Pause_Exception $exception ) {
			return $task_name;
		} catch ( \Throwable $exception ) {
			Util::debug_log( 'Caught a task throwable' );
			return $this->exception_occurred( $exception );
		}
	}

	/**
	 * Retrieve the first page write failure recorded during this export.
	 *
	 * @return \WP_Error|null
	 */
	protected function get_page_write_error() {
		$message = $this->options->get( 'archive_page_write_error' );
		if ( is_string( $message ) && '' !== $message ) {
			return new \WP_Error( 'ss_page_write_failed', esc_html( $message ) );
		}

		return null;
	}

	/**
	 * Cleanup the task.
	 *
	 * @param string $task_name Task name.
	 *
	 * @return void
	 */
	protected function task_cleanup( $task_name ) {
		$task = $this->get_task_object( $task_name );

		if ( $task && method_exists( $task, 'cleanup' ) ) {
			Util::debug_log( "Cleaning on first run for task: " . $task_name );
			$task->cleanup();
		}
	}

	/**
	 * This is run at the end of the job, after task() has returned false
	 * @return void
	 */
	protected function complete() {
		Util::debug_log( "Completing the job" );

		// Error and exception handlers persist an end time before queueing the
		// cancellation cleanup task. Once that task empties the queue, only clear
		// background-process state; never overwrite the terminal result with a
		// misleading Done/success event.
		if ( $this->is_job_done() ) {
			$this->task_list = array();
			$this->options->set( 'archive_task_list', array() )->save();
			parent::complete();
			return;
		}

		$this->set_current_task( 'done' );

		$end_time    = Util::formatted_datetime();
		$start_time  = $this->options->get( 'archive_start_time' );
		$duration    = strtotime( $end_time ) - strtotime( $start_time );
		$time_string = gmdate( "H:i:s", $duration );

		$this->task_list = array();
		$this->options
			->set( 'archive_end_time', $end_time )
			->set( 'archive_task_list', array() );

		$this->save_status_message(
			sprintf(
				/* translators: %s: export duration in hours, minutes, and seconds. */
				__( 'Done! Finished in %s', 'simply-static' ),
				$time_string
			)
		);
		parent::complete();

		do_action( 'ss_completed', 'success' );
	}


	/**
	 * Cancel the currently running job
	 * @return void
	 */
	public function cancel() {
		if ( ! $this->is_job_done() ) {
			// Publish cancellation before cleanup or dispatch. Resuming a paused job
			// first creates a race where a worker can execute real tasks before the
			// cancellation flag becomes visible.
			update_option( $this->get_status_key(), self::STATUS_CANCELLED );

			$end_time       = Util::formatted_datetime();
			$this->task_list = array();
			$this->options
				->set( 'archive_end_time', $end_time )
				->set( 'archive_task_list', array() )
				->save();

			$cancel_task = $this->get_cancel_task();
			$cancel_task->perform();

			parent::cancel();
		} else {
			Util::debug_log( "Can't cancel; job is done" );
		}
	}

	/**
	 * Create the cancellation cleanup task.
	 *
	 * @return Cancel_Task
	 */
	protected function get_cancel_task() {
		return new Cancel_Task();
	}

	/**
	 * Is the job done?
	 * @return boolean True if done, false if not
	 */
	public function is_job_done() {
		$start_time = $this->options->get( 'archive_start_time' );
		$end_time   = $this->options->get( 'archive_end_time' );
		// we're done if the start and end time are null (never run) or if
		// the start and end times are both set
		return ( $start_time == null && $end_time == null ) || ( $start_time != null && $end_time != null );
	}

	public function is_running() {
		if ( $this->is_paused() ) {
			return false;
		}

		if ( $this->is_cancelled() ) {
			return false;
		}
		$start_time = $this->options->get( 'archive_start_time' );

		return $start_time != null && ! $this->is_job_done();
	}

	/**
	 * Repair a legacy terminal queue before the ordinary health check dispatches
	 * it again. A failed task must have been replaced by `cancel`; seeing the
	 * original task after the terminal error was saved means a callback ended the
	 * request in the narrow pre-persistence window used by older versions.
	 */
	public function handle_cron_healthcheck() {
		$this->recover_orphaned_terminal_queue();
		parent::handle_cron_healthcheck();
	}

	/** Replace only an unlocked, failed terminal queue with its cleanup task. */
	protected function recover_orphaned_terminal_queue() {
		if ( ! $this->has_orphaned_terminal_queue() || $this->has_active_process_lock() ) {
			return;
		}

		if ( false === $this->lock_process() ) {
			return;
		}

		try {
			// Re-check after taking the worker lock so a concurrent request cannot
			// finish or replace this queue between detection and repair.
			if ( ! $this->has_orphaned_terminal_queue() ) {
				return;
			}

			$batches = $this->get_batches();
			$first   = ! empty( $batches ) ? array_shift( $batches ) : null;
			if ( ! is_object( $first ) || empty( $first->key ) ) {
				return;
			}

			$this->update( $first->key, array( 'cancel' ) );
			foreach ( $batches as $batch ) {
				if ( is_object( $batch ) && ! empty( $batch->key ) ) {
					$this->delete( $batch->key );
				}
			}

			Util::debug_log( 'Recovered an orphaned terminal export queue; cleanup will continue from the cancel task.' );
		} finally {
			$this->unlock_process();
		}
	}

	/** Return whether a failed terminal export still contains real work. */
	protected function has_orphaned_terminal_queue() {
		if ( ! $this->is_queued() || $this->is_paused() || $this->is_cancelled() ) {
			return false;
		}

		$end_time = $this->options->get( 'archive_end_time' );
		$messages = $this->options->get( 'archive_status_messages' );
		$error    = is_array( $messages ) && isset( $messages['error'] ) ? $messages['error'] : null;
		$error_message = is_array( $error ) && isset( $error['message'] ) ? $error['message'] : $error;

		return null !== $end_time
			&& is_scalar( $error_message )
			&& '' !== trim( (string) $error_message )
			&& 'cancel' !== $this->get_queued_task();
	}

	/**
	 * Return the current archive creation progress as a percentage.
	 *
	 * @return int Progress from 0 to 100.
	 */
	public function get_progress() {
		if ( $this->is_job_done() ) {
			return 100;
		}

		$task_list    = array_values( $this->get_task_list() );
		$current_task = $this->get_current_queued_task();

		if ( empty( $task_list ) || empty( $current_task ) ) {
			return 0;
		}

		if ( 'done' === $current_task ) {
			return 100;
		}

		$task_index = array_search( $current_task, $task_list, true );

		if ( false === $task_index ) {
			return 0;
		}

		$task_progress = $this->get_task_progress( $current_task );
		$task_fraction = is_numeric( $task_progress ) ? max( 0, min( 100, (int) $task_progress ) ) / 100 : 0;
		$progress      = ( ( $task_index + $task_fraction ) / count( $task_list ) ) * 100;

		return max( 0, min( 99, (int) floor( $progress ) ) );
	}

	/** Return the task name at the head of the persisted queue. */
	public function get_queued_task() {
		return $this->get_current_queued_task();
	}

	/**
	 * Get the task currently stored in the queue.
	 *
	 * @return string|null
	 */
	protected function get_current_queued_task() {
		$batches = $this->get_batches( 1 );
		$batch   = ! empty( $batches ) ? reset( $batches ) : null;

		if ( ! empty( $batch->data ) && is_array( $batch->data ) ) {
			foreach ( $batch->data as $task_name ) {
				if ( is_string( $task_name ) ) {
					return $task_name;
				}
			}
		}

		return $this->get_current_task();
	}

	/**
	 * Get percentage progress for tasks that expose countable work.
	 *
	 * @param string $task_name Task name.
	 *
	 * @return int|null
	 */
	protected function get_task_progress( $task_name ) {
		if ( 'create_zip_archive' === $task_name ) {
			$total_files = (int) $this->options->get( 'zip_total_files' );
			$offset      = (int) $this->options->get( 'zip_batch_offset' );

			if ( $total_files > 0 ) {
				return (int) floor( min( 100, max( 0, ( $offset / $total_files ) * 100 ) ) );
			}
		}

		$task = $this->get_task_object( $task_name );

		if ( ! $task || ! method_exists( $task, 'get_processed_pages' ) || ! method_exists( $task, 'get_total_pages' ) ) {
			return null;
		}

		try {
			$total_pages = (int) $task->get_total_pages();

			if ( $total_pages <= 0 ) {
				return null;
			}

			$processed_pages = (int) $task->get_processed_pages();

			return (int) floor( min( 100, max( 0, ( $processed_pages / $total_pages ) * 100 ) ) );
		} catch ( \Throwable $e ) {
			return null;
		}
	}

	/**
	 * Return the current task
	 * @return string The current task
	 */
	public function get_current_task() {
		return $this->current_task;
	}

	/**
	 * Clear request-local task state after an administrator resets the queue.
	 *
	 * Queue/status persistence is cleared by the reset controller. This method
	 * prevents the existing in-memory job instance from continuing to report a
	 * stale task during the remainder of that request.
	 *
	 * @return void
	 */
	public function reset_runtime_state() {
		$this->current_task       = null;
		$this->task_list          = array();
		$this->is_task_processing = false;
		$this->options->set( 'archive_task_list', array() )->save();
	}

	/**
	 * Set the current task name
	 *
	 * @param string $task_name The name of the current task
	 */
	protected function set_current_task( $task_name ) {
		$this->current_task = $task_name;
	}

	/**
	 * Find the next task on our task list
	 * @return string|null       The name of the next task, or null if none
	 */
	protected function find_next_task() {
		$task_name = $this->get_current_task();
		$task_list = $this->get_task_list();
		$index     = array_search( $task_name, $task_list );
		if ( $index === false ) {
			return null;
		}

		$index += 1;
		if ( ( $index ) >= count( $task_list ) ) {
			return null;
		} else {
			return $task_list[ $index ];
		}
	}

	/**
	 * Add a message to the array of status messages for the job
	 *
	 * Providing a unique key for the message is optional. If one isn't
	 * provided, the state_name will be used. Using the same key more than once
	 * will overwrite previous messages.
	 *
	 * @param string $message Message to display about the status of the job
	 * @param string $key Unique key for the message
	 * @param boolean $unique If unique, the key, if exists, will get a suffix.
	 *
	 * @return void
	 */
	public function save_status_message( $message, $key = null, $unique = false ) {
		$task_name = $key ?: $this->get_current_task();
		$this->options
			->add_status_message( $message, $task_name, $unique )
			->save();
		Util::debug_log( 'Status message: [' . $task_name . '] ' . $message );
	}

	/**
	 * Add a status message about the exception and cancel the job
	 *
	 * @param \Throwable $exception The throwable that occurred.
	 *
	 * @return void
	 */
	protected function exception_occurred( $exception ) {
		Util::debug_log( "An exception occurred: " . $exception->getMessage() );
		Util::debug_log( $exception );

		$message = sprintf(
			/* translators: %s: exception message. */
			__( 'An exception occurred: %s', 'simply-static' ),
			esc_html( $exception->getMessage() )
		);
		$this->options->set( 'archive_end_time', Util::formatted_datetime() );
		$this->save_status_message( $message, 'error' );
		$this->defer_terminal_notification( 'exception', $message );

		return 'cancel';
	}

	/**
	 * Add a status message about the error and cancel the job
	 *
	 * @param WP_Error $wp_error The error that occurred
	 *
	 * @return void
	 */
	protected function error_occurred( $wp_error ) {
		Util::debug_log( "An error occurred: " . $wp_error->get_error_message() );
		Util::debug_log( $wp_error );

		$message = sprintf(
			/* translators: %s: error message. */
			__( 'An error occurred: %s', 'simply-static' ),
			$wp_error->get_error_message()
		);
		$this->options->set( 'archive_end_time', Util::formatted_datetime() );
		$this->save_status_message( $message, 'error' );
		$this->defer_terminal_notification( 'error', $message );

		return 'cancel';
	}

	/**
	 * Defer terminal callbacks until the failed task has become `cancel` in the
	 * durable queue. Webhook callbacks are external integration code and may end
	 * the request; the queue must already be recoverable before they run.
	 */
	protected function defer_terminal_notification( $result, $message ) {
		$this->pending_terminal_notification = array(
			'result'  => (string) $result,
			'message' => (string) $message,
		);
	}

	/** Publish a deferred terminal callback after the queue transition is safe. */
	protected function after_batch_persisted() {
		if ( ! is_array( $this->pending_terminal_notification ) ) {
			return;
		}

		$notification = $this->pending_terminal_notification;
		$this->pending_terminal_notification = null;

		try {
			do_action( 'ss_completed', $notification['result'], $notification['message'] );
		} catch ( \Throwable $exception ) {
			// The terminal result is already persisted and the queue now contains
			// only cleanup work. A broken integration callback must not stop that
			// cleanup from draining.
			Util::debug_log( 'A terminal export callback failed: ' . $exception->getMessage() );
		}
	}

	/**
	 * Shutdown handler for fatal error reporting
	 * @return void
	 */
	public function shutdown_handler() {
		// Note: this function must be public in order to function properly.

		// Only act when this process is actually executing a background task.
		// Without this guard, a fatal error on any WordPress page load
		// (e.g. a broken theme template fetched by the crawler) would cancel
		// the running export because the constructor registers this handler
		// on every request where a job is active.
		if ( ! $this->is_task_processing ) {
			return;
		}

		$error = error_get_last();
		// only trigger on actual errors, not warnings or notices
		if ( $error && in_array( $error['type'], array( E_ERROR, E_CORE_ERROR, E_USER_ERROR ) ) ) {
			$this->clear_scheduled_event();
			$this->unlock_process();
			$this->cancel_process();

			$end_time = Util::formatted_datetime();
			$this->options
				->set( 'archive_end_time', $end_time )
				->save();

			$error_message = sprintf(
				/* translators: 1: PHP error type, 2: error message, 3: file path, 4: line number. */
				__( '(%1$s) %2$s in <b>%3$s</b> on line <b>%4$d</b>', 'simply-static' ),
				$error['type'],
				$error['message'],
				$error['file'],
				$error['line']
			);

			$message = sprintf(
				/* translators: %s: formatted PHP error details. */
				__( 'Error: %s', 'simply-static' ),
				$error_message
			);
			Util::debug_log( $message );
			$this->save_status_message( $message, 'error' );
		}
	}

	/**
	 * Maybe cancel task if schedule is blocked.
	 *
	 * @param null $return return value.
	 *
	 * @return string
	 */
	public function maybe_wp_die( $return = null ) {
		return 'cancel';
	}
}
