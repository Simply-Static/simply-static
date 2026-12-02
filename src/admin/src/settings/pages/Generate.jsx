import { useContext, useRef, useState } from '@wordpress/element';
import { SettingsContext } from '../context/SettingsContext';
import useInterval from '../../hooks/useInterval';
import { getDiagnosticSummary } from '../utils/diagnostics';
import ActivityLog from '../components/ActivityLog';
import ExportLog from '../components/ExportLog';
import Sites from '../components/Sites';
import OperationsMode from '../components/OperationsMode';
import StudioIcon from '../components/StudioIcon';

const { __, _n, sprintf } = wp.i18n;

function OverviewCard( { title, icon, action, children } ) {
    return <section className="ss-panel ss-overview-card" aria-label={ title }>
        <div className="ss-widget-header">
            <h2><StudioIcon name={ icon } />{ title }</h2>
            { action }
        </div>
        <div className="ss-overview-card-body">{ children }</div>
    </section>;
}

function getPushStatus( { statusAvailability, isStarting, isRunning, isPaused, isRollbackRunning, lastPush, lastExportEnd } ) {
    if ( isStarting ) return statusAvailability === 'unavailable' ? __( 'Waiting for push status…', 'simply-static' ) : __( 'Starting push…', 'simply-static' );
    if ( statusAvailability === 'unavailable' ) return __( 'Status unavailable', 'simply-static' );
    if ( isRollbackRunning ) return __( 'Rollback in progress', 'simply-static' );
    if ( isPaused ) return __( 'Push paused', 'simply-static' );
    if ( isRunning ) return __( 'Pushing changes', 'simply-static' );
    if ( statusAvailability !== 'ready' ) return __( 'Checking status…', 'simply-static' );
    if ( lastPush.result === 'error' ) return __( 'Push failed', 'simply-static' );
    if ( lastPush.result === 'cancel' ) return __( 'Push cancelled', 'simply-static' );
    if ( lastPush.result === 'done' ) return __( 'Push completed', 'simply-static' );
    return lastExportEnd ? __( 'Push ended', 'simply-static' ) : __( 'No pushes yet', 'simply-static' );
}

function PushStatus() {
    const context = useContext( SettingsContext );
    const { isStarting, isRunning, isPaused, isRollbackRunning, lastPush, lastExportEnd, statusAvailability, isDelayed, checkIfRunning } = context;
    // The shared poll follows active jobs. Watch for pushes started in another tab while idle.
    const watchIdle = statusAvailability === 'ready' && !isStarting && !isRunning && !isPaused && !isDelayed && !isRollbackRunning;
    useInterval( () => { if ( !document.hidden ) checkIfRunning(); }, watchIdle ? 10000 : null );
    const progress = ( isRunning || isPaused ) && !lastExportEnd && !isRollbackRunning &&
        statusAvailability === 'ready' && Number.isFinite( lastPush.progress );
    return <div className="ss-push-status">
        { isStarting && <StudioIcon name="refresh" className="ss-starting-spinner" /> }
        <span role="status">{ getPushStatus( context ) }</span>
        { progress && <span className="ss-progress-line">
            <progress value={ lastPush.progress } max="100" aria-label={ __( 'Push progress', 'simply-static' ) } />
            { lastPush.progress }%
        </span> }
    </div>;
}

function DiagnosticsWidget() {
    const { configs, passedChecks } = useContext( SettingsContext );
    const { issue, label, icon, href, total, passed } = getDiagnosticSummary( configs, passedChecks );
    const action = <a className="ss-widget-action" href={ href }>
        { issue ? __( 'Review issues', 'simply-static' ) : __( 'View diagnostics', 'simply-static' ) } <StudioIcon name="next" />
    </a>;
    return <OverviewCard title={ __( 'Diagnostics', 'simply-static' ) } icon={ icon } action={ action }>
        <strong className="ss-overview-value">{ label }</strong>
        { total > 0 && <div className={ 'ss-check-meter' + ( issue ? ' has-issues' : '' ) } aria-hidden="true">
            <span style={ { width: ( passed / total * 100 ) + '%' } } />
        </div> }
        { issue && <span className="ss-first-issue">{ issue.name }</span> }
    </OverviewCard>;
}

function PendingChanges( { changes, reviewChanges } ) {
    useInterval( () => { if ( !document.hidden ) changes.refreshIfStale(); }, 30000 );
    const ready = changes.state === 'ready';
    const needsReview = ready && ( changes.fullRequired || changes.total > 0 );
    const action = needsReview && <button type="button" className="ss-widget-action" aria-haspopup="dialog"
        onClick={ event => reviewChanges( event.currentTarget ) }>
        { __( 'Review Changes', 'simply-static' ) } <StudioIcon name="next" />
    </button>;
    return <OverviewCard title={ __( 'Unpushed changes', 'simply-static' ) } icon="edit" action={ action }>
        { ready && <div className="ss-change-metric">
            <strong className="ss-overview-value">{ sprintf( _n( '%d change', '%d changes', changes.total, 'simply-static' ), changes.total ) }</strong>
            { changes.fullRequired && <span className="ss-status-pill warning">{ __( 'Full Site push required', 'simply-static' ) }</span> }
        </div> }
        { ready && !changes.fullRequired && <span className="ss-widget-note">
            { changes.total ? __( 'Waiting for the next push.', 'simply-static' ) : __( 'No pending changes', 'simply-static' ) }
        </span> }
        { changes.state === 'loading' && <span className="ss-widget-note">{ __( 'Checking for changes…', 'simply-static' ) }</span> }
        { changes.state === 'unavailable' && <div className="ss-change-metric">
            <span className="ss-widget-note">{ __( 'Changes could not be checked.', 'simply-static' ) }</span>
            <button type="button" className="ss-widget-action" onClick={ changes.refresh }>{ __( 'Check again', 'simply-static' ) }</button>
        </div> }
    </OverviewCard>;
}

export default function Generate( { changes, reviewChanges } ) {
    const [ counts, setCounts ] = useState( null );
    const [ filters, setFilters ] = useState( { status: '', fileType: '', search: '' } );
    const exportHeading = useRef( null );
    if ( options.is_network ) return <div className="ss-panel ss-data-table ss-network-sites"><Sites /></div>;

    const canGenerate = options.can_generate !== false;
    const showChanges = options.can_manage_settings !== false;
    const showLogs = options.can_view_activity_log;
    const showDiagnostics = options.can_view_diagnostics && ( !options.allowed_pages || options.allowed_pages.includes( '/diagnostics' ) );
    const isFiltered = !!( filters.status || filters.fileType || filters.search );
    function reviewErrors() {
        setFilters( { status: 'errors', fileType: '', search: '' } );
        exportHeading.current?.focus();
        exportHeading.current?.scrollIntoView?.( { block: 'nearest' } );
    }
    return <div className="inner-settings ss-overview">
        { options.operations_mode?.enabled && !options.operations_mode.unlocked && <OperationsMode locked /> }
        <div className="ss-overview-widgets">
            { ( showLogs || canGenerate ) && <section className="ss-panel ss-activity-widget" aria-labelledby="ss-activity-heading">
                <div className="ss-widget-header">
                    <h2 id="ss-activity-heading"><StudioIcon name="activity" />{ showLogs ? __( 'Activity Log', 'simply-static' ) : __( 'Push status', 'simply-static' ) }</h2>
                    { canGenerate && <PushStatus /> }
                </div>
                { showLogs && <ActivityLog limit={ 3 } /> }
            </section> }
            { ( showDiagnostics || showChanges ) && <div className="ss-overview-insights">
                { showDiagnostics && <DiagnosticsWidget /> }
                { showChanges && <PendingChanges changes={ changes } reviewChanges={ reviewChanges } /> }
            </div> }
        </div>
        { showLogs && <section className="ss-panel ss-export-widget" aria-labelledby="ss-export-heading">
            <div className="ss-widget-header">
                <h2 id="ss-export-heading" tabIndex={ -1 } ref={ exportHeading }><StudioIcon name="link" />{ __( 'Export Log', 'simply-static' ) }</h2>
                { counts && <div className="ss-overview-caption">
                    { isFiltered && <button type="button" onClick={ () => {
                        setFilters( { status: '', fileType: '', search: '' } );
                        exportHeading.current?.focus();
                    } }>
                        { __( 'Clear filters', 'simply-static' ) }
                    </button> }
                    <span>{ isFiltered && counts.matching !== counts.total
                        ? sprintf(
                            /* translators: 1: number of matching URLs, 2: total URLs. */
                            _n( '%1$s of %2$s URL', '%1$s of %2$s URLs', counts.total, 'simply-static' ),
                            counts.matching.toLocaleString(), counts.total.toLocaleString()
                        )
                        : sprintf( _n( '%s URL', '%s URLs', counts.total, 'simply-static' ), counts.total.toLocaleString() )
                    }</span>
                    { counts.errors > 0 && <button type="button" onClick={ reviewErrors }>
                        { sprintf( _n( 'Review %d HTTP error', 'Review %d HTTP errors', counts.errors, 'simply-static' ), counts.errors ) } <StudioIcon name="next" />
                    </button> }
                </div> }
            </div>
            <ExportLog onCounts={ setCounts } filters={ filters } setFilters={ setFilters } />
        </section> }
        { !showLogs && !canGenerate && !showChanges && !showDiagnostics && <p>{ __( 'Your role does not have access to push activity.', 'simply-static' ) }</p> }
    </div>;
}
