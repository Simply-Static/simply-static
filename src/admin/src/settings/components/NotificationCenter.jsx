import StudioIcon from './StudioIcon';
import { useEffect, useRef } from '@wordpress/element';

const { __, _n, sprintf } = wp.i18n;

export function ChangeSummary( { changes } ) {
    const { total, fullRequired, state } = changes;
    const pending = total > 0;
    const countText = pending ? sprintf( _n( '%d unpushed change', '%d unpushed changes', total, 'simply-static' ), total ) : '';
    const categories = [
        [ __( 'Content', 'simply-static' ), changes.counts?.content ],
        [ __( 'Media', 'simply-static' ), changes.counts?.media ],
        [ __( 'Deleted', 'simply-static' ), changes.counts?.deleted ],
    ].filter( ( [ , count ] ) => Number.isSafeInteger( count ) && count > 0 );
    return <div aria-live="polite">
                { fullRequired && <div className="ss-notification-row"><span className="ss-notice-icon warning"><StudioIcon name="warning" /></span>
                    <div><strong>{ __( 'Full Site push required', 'simply-static' ) }</strong>
                    <p>{ changes.reason || __( 'A site-wide change requires a Full Site export to refresh all affected pages and archives.', 'simply-static' ) }</p></div></div> }
                { pending && <div className="ss-notification-row"><span className="ss-notice-icon"><StudioIcon name="edit" /></span>
                    <div><strong>{ countText }</strong>
                    { categories.length ? <dl className="ss-change-counts">
                        { categories.map( ( [ label, value ] ) => <div key={ label }><dt>{ label }</dt><dd>{ value }</dd></div> ) }
                    </dl> : <p>{ __( 'WordPress changes waiting for your next push.', 'simply-static' ) }</p> }</div></div> }
                { state === 'unavailable' && <p className="ss-notice-message">{ __( 'Changes could not be checked.', 'simply-static' ) }</p> }
                { state === 'loading' && <p className="ss-notice-message">{ __( 'Checking for changes…', 'simply-static' ) }</p> }
                { state === 'ready' && !pending && !fullRequired && <div className="ss-notification-row"><span className="ss-notice-icon quiet"><StudioIcon name="check" /></span>
                    <div><strong>{ __( 'No pending changes', 'simply-static' ) }</strong><p>{ __( 'Tracked changes will appear here.', 'simply-static' ) }</p></div></div> }
            </div>;
}

export default function NotificationCenter( { changes, canReview, onReview, open, setOpen, trigger } ) {
    const panel = useRef( null );
    const { total, fullRequired, state, details } = changes;
    const pending = total > 0;
    const attention = fullRequired || state === 'unavailable';
    const countText = pending ? sprintf( _n( '%d unpushed change', '%d unpushed changes', total, 'simply-static' ), total ) : '';
    const title = __( 'Notifications', 'simply-static' );

    useEffect( () => {
        if ( !open ) return;
        function outside( event ) {
            if ( !panel.current?.contains( event.target ) ) setOpen( false );
        }
        function escape( event ) {
            if ( event.key === 'Escape' ) { setOpen( false ); trigger.current?.focus(); }
        }
        document.addEventListener( 'pointerdown', outside );
        document.addEventListener( 'focusin', outside );
        document.addEventListener( 'keydown', escape );
        return () => {
            document.removeEventListener( 'pointerdown', outside );
            document.removeEventListener( 'focusin', outside );
            document.removeEventListener( 'keydown', escape );
        };
    }, [ open ] );

    return <div className="ss-notifications" ref={ panel }>
        <button ref={ trigger } type="button" className="ss-notification-trigger"
            aria-expanded={ open } aria-controls="ss-notification-panel" title={ title }
            aria-label={ [ title, countText, fullRequired && __( 'Full Site push required', 'simply-static' ) ].filter( Boolean ).join( ', ' ) }
            onClick={ () => { if ( !open ) changes.refreshIfStale(); setOpen( !open ); } }>
            <StudioIcon name="alerts" aria-hidden="true" />
            { ( pending || attention ) && <span aria-hidden="true" className={ attention ? 'ss-bell-count needs-attention' : 'ss-bell-count' }>
                { pending ? ( total > 99 ? '99+' : total ) : '!' }
            </span> }
        </button>
        { open && <section id="ss-notification-panel" aria-label={ title } className="ss-header-popover ss-notification-panel">
            <header><h2>{ title }</h2><button type="button" onClick={ changes.refresh } aria-label={ __( 'Refresh notifications', 'simply-static' ) } title={ __( 'Refresh notifications', 'simply-static' ) }><StudioIcon name="refresh" /></button></header>
            <ChangeSummary changes={ changes } />
            { canReview && details && ( pending || fullRequired ) && <footer>
                <button type="button" className="ss-notice-link" aria-label={ pending ? sprintf( _n( 'Review %d unpushed change', 'Review %d unpushed changes', total, 'simply-static' ), total ) : __( 'Review Full Site requirement', 'simply-static' ) }
                    onClick={ () => { onReview( trigger.current ); } }>{ __( 'Review Changes', 'simply-static' ) } <span aria-hidden="true">→</span></button>
            </footer> }
        </section> }
    </div>;
}
