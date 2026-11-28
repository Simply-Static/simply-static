import StudioIcon from './StudioIcon';
import { useContext, useEffect, useLayoutEffect, useRef, useState } from '@wordpress/element';
import { Box, Flex } from '@chakra-ui/react';
import { Tooltip } from '@wordpress/components';
import EnvironmentSwitcher from './EnvironmentSwitcher';
import NotificationCenter from './NotificationCenter';
import PublishingControls from './PublishingControls';
import { WorkspaceSearch } from './WorkspaceSearch';
import { SettingsContext } from '../context/SettingsContext';
import { getDiagnosticSummary } from '../utils/diagnostics';
import { hrefFor } from '../utils/navigation';

const { __ } = wp.i18n;

function DiagnosticsIndicator( { current } ) {
    const { configs, passedChecks } = useContext( SettingsContext );
    const { total, passed, issue, label, icon, href } = getDiagnosticSummary( configs, passedChecks );
    const description = [ __( 'Diagnostics', 'simply-static' ), label, issue && __( 'Needs attention', 'simply-static' ) ].filter( Boolean ).join( ' · ' );
    return <a className="ss-diagnostics-indicator" href={ href } aria-current={ current ? 'page' : undefined }
        aria-label={ description } title={ description }>
        <StudioIcon name={ icon } />
        { total > 0 && <span>{ passed }/{ total }</span> }
    </a>;
}

export default function WorkspaceHeader( { groups, children, page, group, hasEnvironments, locked, isStudio, changingEnvironment, onBusyChange, reviewChanges, changes, notificationsOpen, setNotificationsOpen, notificationTrigger, pro, navigate } ) {
    const [ searching, setSearching ] = useState( false );
    const screenTabs = useRef( null );
    useLayoutEffect( () => {
        const tabs = document.getElementById( 'screen-meta-links' );
        if ( !tabs ) return;
        // Move the native buttons together so WordPress keeps their handlers and panel associations.
        const originalPosition = document.createComment( 'screen-meta-links' );
        tabs.before( originalPosition );
        screenTabs.current.appendChild( tabs );
        const mobile = window.matchMedia( '(max-width: 782px)' );
        function closeMobileHelp() {
            const help = tabs.querySelector( '#contextual-help-link' );
            if ( !mobile.matches || !help ) return;
            const panel = document.getElementById( help.getAttribute( 'aria-controls' ) );
            if ( !panel?.getClientRects().length && help.getAttribute( 'aria-expanded' ) !== 'true' ) return;
            if ( panel?.contains( document.activeElement ) || document.activeElement === help ) {
                screenTabs.current.closest( 'header' ).querySelector( '.ss-search-trigger' )?.focus( { preventScroll: true } );
            }
            // WordPress also restores the sibling Screen Options control when it closes Help.
            help.click();
        }
        closeMobileHelp();
        mobile.addEventListener( 'change', closeMobileHelp );
        return () => {
            mobile.removeEventListener( 'change', closeMobileHelp );
            originalPosition.replaceWith( tabs );
        };
    }, [] );
    const showNotifications = !options.is_network && options.can_manage_settings !== false;
    const pages = groups.flatMap( group => group.pages );
    const allowed = path => pages.some( page => page.path === path );
    const isSubpage = page && page.path !== '/' && group.label !== page.title;
    useEffect( () => {
        function shortcut( event ) {
            if ( event.defaultPrevented || event.repeat || event.altKey || event.ctrlKey || event.metaKey || event.key !== '/' ||
                event.target.closest?.( 'input,textarea,select,[contenteditable="true"],[role="dialog"]' ) ) return;
            event.preventDefault();
            setSearching( true );
        }
        document.addEventListener( 'keydown', shortcut );
        return () => document.removeEventListener( 'keydown', shortcut );
    }, [] );

    const logo = options.logo && <img className="ss-brand-logo" src={ options.logo } alt={ __( 'Simply Static', 'simply-static' ) } />;
    return <>
        <Box as="header" className="ss-workspace-header">
            <Flex className="ss-command-bar" align="center" justify="space-between" gap="12px">
                <div className="ss-workspace-nav">
                    { logo && allowed( '/' ) ? <a href={ hrefFor( '/' ) } className="ss-brand-home" aria-label={ __( 'Simply Static dashboard', 'simply-static' ) }>{ logo }</a> : logo }
                    { children }
                </div>
                <Flex className="ss-toolbar-actions" align="center" gap="6px">
                    <button type="button" className="ss-search-trigger" aria-label={ __( 'Search settings', 'simply-static' ) } onClick={ () => setSearching( true ) }>
                        <StudioIcon name="search" aria-hidden="true" /><span>{ __( 'Search settings', 'simply-static' ) }</span><kbd>/</kbd>
                    </button>
                    { allowed( '/diagnostics' ) && <DiagnosticsIndicator current={ page?.path === '/diagnostics' } /> }
                    { showNotifications && <NotificationCenter open={ notificationsOpen } setOpen={ setNotificationsOpen } trigger={ notificationTrigger } changes={ changes } canReview={ pro } onReview={ reviewChanges } /> }
                    { allowed( '/debug' ) && options.can_manage_settings && options.log_file &&
                        <Tooltip placement="bottom-end" delay={ 200 } className="ss-debug-tooltip"
                            text={ __( 'Download the debug log to troubleshoot a push or share it with support.', 'simply-static' ) }>
                            <a className="ss-debug-download" href={ options.log_file } download aria-label={ __( 'Download debug log', 'simply-static' ) }>
                                <StudioIcon name="download" /><span>{ __( 'Debug log', 'simply-static' ) }</span>
                            </a>
                        </Tooltip> }
                </Flex>
            </Flex>
            <div className="ss-screen-tabs" ref={ screenTabs } />
        </Box>
        <div className="ss-site-workspace">
            <div className="ss-dashboard-header">
                { group && <nav className="ss-breadcrumb" aria-label={ __( 'Breadcrumb', 'simply-static' ) }>
                    { isSubpage && <>
                        { group.pages[ 0 ] === page ? <span>{ group.label }</span> :
                            <a href={ hrefFor( group.pages[ 0 ].path ) }>{ group.label }</a> }
                        <StudioIcon name="next" />
                    </> }
                    <strong aria-current="page">{ isSubpage ? page.title : group.label }</strong>
                </nav> }
                { !options.is_network && options.static_site_url && <a className="ss-static-site-link" href={ options.static_site_url } target="_blank" rel="noopener noreferrer">
                    { __( 'View static site', 'simply-static' ) } <StudioIcon name="external" />
                </a> }
                { hasEnvironments && <EnvironmentSwitcher onBusyChange={ onBusyChange } isRunning={ locked } isStudio={ isStudio } /> }
                { !options.is_network && options.can_generate !== false && <PublishingControls changes={ changes } changingEnvironment={ changingEnvironment } /> }
            </div>
        </div>
        { searching && <WorkspaceSearch groups={ groups } navigate={ navigate } close={ () => setSearching( false ) } /> }
    </>;
}
