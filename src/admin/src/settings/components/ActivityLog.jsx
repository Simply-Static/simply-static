import StudioIcon from './StudioIcon';
import {
	useCallback,
	useContext,
	useEffect,
	useRef,
	useState,
} from '@wordpress/element';
import { SettingsContext } from '../context/SettingsContext';
import { Modal, Notice } from '@wordpress/components';
import apiFetch from '@wordpress/api-fetch';
import useInterval from '../../hooks/useInterval';
import {
	parseActivityLogEntry,
	parseLogResponse,
	toInertLogText,
} from '../utils/log';

const { __ } = wp.i18n;
function ActivityList( { entries } ) {
	return <ol className="ss-activity-list" aria-label={ __( 'Activity Log', 'simply-static' ) }>
		{ entries.map( ( [ key, entry ] ) => {
			const { before, link, after } = parseActivityLogEntry( entry );
			return <li key={ key }>
				<span className="ss-activity-date">{ toInertLogText( entry?.datetime ) }</span>
				<span>{ before }{ before && link ? ' ' : null }
					{ link && <a href={ link.href } target="_blank" rel="noopener noreferrer">{ link.label }</a> }
					{ after && ( before || link ) ? ' ' : null }{ after }</span>
			</li>;
		} ) }
	</ol>;
}

function ActivityLogContent( { limit } ) {
	const [ modalOpen, setModalOpen ] = useState( false );
	const {
		isRunning,
		lastExportEnd,
		isResumed,
		blogId,
		snapshotRollback,
		isRollbackRunning,
	} = useContext( SettingsContext );
	const rollbackMessage =
		snapshotRollback && snapshotRollback.message
			? snapshotRollback.message
			: __(
					'Rollback in progress. Simply Static export actions are locked until the rollback has finished.',
					'simply-static'
			  );
	const rollbackProgress =
		snapshotRollback && snapshotRollback.progress
			? snapshotRollback.progress
			: {};
	const rollbackProgressText = rollbackProgress.label
		? `${ rollbackProgress.label }${
				rollbackProgress.total
					? ` (${ rollbackProgress.percent || 0 }%, ${
							rollbackProgress.completed || 0
					  }/${ rollbackProgress.total })`
					: ''
		  }`
		: rollbackMessage;
	const [ entries, setEntries ] = useState( null );
	const [ loadFailed, setLoadFailed ] = useState( false );
	const activityRequest = useRef( {
		blogId: null,
		controller: null,
		promise: null,
		queued: false,
		sequence: 0,
	} );
	const isMounted = useRef( true );

	const refreshActivityLog = useCallback( () => {
		// Polling is single-flight per site. Aborting a request on every interval
		// starves any endpoint that takes longer than 2.5 seconds and can discard
		// the final completion response when isRunning flips to false.
		if (
			activityRequest.current.promise &&
			activityRequest.current.blogId === blogId
		) {
			// Coalesce all ticks into one trailing refresh. This preserves the slow
			// response while still guaranteeing a final request after completion.
			activityRequest.current.queued = true;
			return activityRequest.current.promise;
		}

		const controller =
			typeof AbortController !== 'undefined'
				? new AbortController()
				: null;
		const sequence = activityRequest.current.sequence + 1;

		const request = {
			path:
				'/simplystatic/v1/activity-log?blog_id=' +
				blogId +
				'&is_network_admin=' +
				options.is_network,
			method: 'GET',
		};
		if ( controller ) {
			request.signal = controller.signal;
		}

		const promise = apiFetch( request )
			.then( ( resp ) => {
				const json = parseLogResponse( resp );
				if ( ! json || ! json.data || typeof json.data !== 'object' ) {
					throw new Error( 'Invalid activity log response' );
				}

				if (
					! isMounted.current ||
					sequence !== activityRequest.current.sequence
				) {
					return;
				}

                const next = Object.entries( json.data ).reverse();
                setLoadFailed( false );
                setEntries( next );
            } )
            .catch( error => {
                if ( isMounted.current && sequence === activityRequest.current.sequence && error?.name !== 'AbortError' ) {
                    setLoadFailed( true );
                }
            } )
			.finally( () => {
				if ( sequence === activityRequest.current.sequence ) {
					const refreshQueued = activityRequest.current.queued;
					activityRequest.current = {
						blogId,
						controller: null,
						promise: null,
						queued: false,
						sequence,
					};

					if ( refreshQueued && isMounted.current ) {
						refreshActivityLog();
					}
				}
			} );

		activityRequest.current = {
			blogId,
			controller,
			promise,
			queued: false,
			sequence,
		};

		return promise;
	}, [ blogId ] );

	useEffect( () => {
		isMounted.current = true;

		return () => {
			isMounted.current = false;
			if ( activityRequest.current.controller ) {
				activityRequest.current.controller.abort();
			}
		};
	}, [] );

	useInterval(
		() => {
			if ( !document.hidden ) refreshActivityLog();
		},
		isRunning ? 2500 : options.can_generate === false ? 10000 : null
	);

	useEffect( () => {
        setEntries( null );
        setModalOpen( false );
        setLoadFailed( false );
    }, [ blogId ] );

	useEffect( () => {
		refreshActivityLog();
	}, [ isRunning, isResumed, lastExportEnd, refreshActivityLog ] );

	const warning = loadFailed && <p role="status" className="ss-log-warning">{ __( 'Could not refresh push activity.', 'simply-static' ) }</p>;
	const emptyState = entries === null ?
		<p className="ss-log-warning" role="status">{ __( 'Loading…', 'simply-static' ) }</p> :
		<div className="ss-activity-empty">
			<StudioIcon name="activity" />
			<strong>{ isRunning ? ( isResumed ? __( 'Resuming the push…', 'simply-static' ) : __( 'Waiting for new push…', 'simply-static' ) ) :
				__( 'No push activity yet', 'simply-static' ) }</strong>
			<span>{ __( 'Export steps appear here as your site is generated.', 'simply-static' ) }</span>
		</div>;

	return (
		<>
			{ isRollbackRunning && (
				<Notice
					status="warning"
					isDismissible={ false }
					className={ 'rollback-lock-notice' }
				>
					<p>
						<StudioIcon name="refresh" />
						<strong>
							{ __( 'Rollback in progress', 'simply-static' ) }
						</strong>
						<span>{ rollbackProgressText }</span>
					</p>
				</Notice>
			) }
			{ warning }
			{ entries?.length ? <ActivityList entries={ limit ? entries.slice( 0, limit ) : entries } /> : !loadFailed && emptyState }
			{ limit && ( entries?.length > 0 || modalOpen ) && (
				<button className="ss-activity-open" type="button" aria-haspopup="dialog" onClick={ () => setModalOpen( true ) }>
					{ __( 'Show all activity', 'simply-static' ) } <StudioIcon name="next" />
				</button>
			) }
			{ modalOpen && (
				<Modal title={ __( 'Activity Log', 'simply-static' ) } className="ss-activity-modal" onRequestClose={ () => setModalOpen( false ) }>
					{ warning }
					{ entries?.length ? <ActivityList entries={ entries } /> : !loadFailed && emptyState }
				</Modal>
			) }
		</>
	);
}

export default function ActivityLog( props ) {
    const { isStarting } = useContext( SettingsContext );
    if ( isStarting ) return <div className="ss-activity-empty ss-activity-starting">
        <StudioIcon name="publish" />
        <strong>{ __( 'Preparing your push', 'simply-static' ) }</strong>
        <span>{ __( 'The first export steps will appear here automatically.', 'simply-static' ) }</span>
    </div>;
    return <ActivityLogContent { ...props } />;
}
