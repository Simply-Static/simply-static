import { applyFilters } from '@wordpress/hooks';
import { Modal, Notice } from '@wordpress/components';
import { useContext, useEffect, useRef, useState } from '@wordpress/element';
import { SettingsContext } from '../context/SettingsContext';
import Builds from '../pages/Builds';
import Generate from '../pages/Generate';
import GeneralSettings from '../pages/GeneralSettings';
import DeploymentSettings from '../pages/DeploymentSettings';
import FormSettings from '../pages/FormSettings';
import SearchSettings from '../pages/SearchSettings';
import Optimize from '../pages/Optimize';
import HideWP from '../pages/HideWP';
import Workflow from '../pages/Workflow';
import IntegrationsSettings from '../pages/IntegrationsSettings';
import Diagnostics from '../pages/Diagnostics';
import Utilities from '../pages/Utilities';
import BasicAuthSettings from '../pages/BasicAuthSettings';
import DebugSettings from '../pages/DebugSettings';
import UAMSettings from '../pages/UAMSettings';
import MobileNavigation from './MobileNavigation';
import WorkspaceHeader from './WorkspaceHeader';
import PendingChangesModal from './PendingChangesModal';
import { ChangeSummary } from './NotificationCenter';
import usePendingChanges from '../../hooks/usePendingChanges';
import { revealSetting } from './WorkspaceSearch';
import { canConfigureDeployment } from '../utils/deployment';
import { hrefFor, routeFromHash } from '../utils/navigation';
import VersionInfo from './VersionInfo';
import SettingsSection from './SettingsSection';
import SettingsLink, { SettingsScreenContext } from './SettingsLink';
import SaveSettingsButton from './SaveSettingsButton';

const { __ } = wp.i18n;

const coreSections = [
    { menuSlug: 'simply-static-generate', label: __( 'Dashboard', 'simply-static' ), pages: [
        { path: '/', title: __( 'Dashboard', 'simply-static' ), keywords: __( 'Site overview', 'simply-static' ), screen: Generate },
    ] },
    { menuSlug: 'simply-static-settings', label: __( 'Settings', 'simply-static' ), pages: [
        { path: '/general', title: __( 'General', 'simply-static' ), hint: __( 'Set up the links, pages, and files in your static export.', 'simply-static' ), screen: GeneralSettings },
        { path: '/deployment', title: __( 'Deployment', 'simply-static' ), hint: __( 'Choose where each push delivers your static site.', 'simply-static' ), screen: DeploymentSettings },
        { path: '/forms', title: __( 'Forms', 'simply-static' ), hint: __( 'Keep forms and comments working after publication.', 'simply-static' ), screen: FormSettings },
        { path: '/search', title: __( 'Search', 'simply-static' ), hint: __( 'Set up search for visitors to your published site.', 'simply-static' ), screen: SearchSettings },
        { path: '/optimize', title: __( 'Optimization', 'simply-static' ), hint: __( 'Choose how your site loads scripts, styles, and images.', 'simply-static' ), screen: Optimize },
        { path: '/basic-auth', title: __( 'Basic Auth', 'simply-static' ), hint: __( 'Password-protect the WordPress site you publish from and give the exporter access.', 'simply-static' ), screen: BasicAuthSettings },
        { path: '/hide-wp', title: __( 'Hide WP', 'simply-static' ), hint: __( 'Choose which WordPress paths and metadata appear in exported pages.', 'simply-static' ), screen: HideWP },
        { path: '/workflow', title: __( 'Workflow', 'simply-static' ), hint: __( 'Choose when to publish and what to update with each push.', 'simply-static' ), screen: Workflow },
        { path: '/utilities', title: __( 'Utilities', 'simply-static' ), hint: __( 'Back up, transfer, or recover your configuration.', 'simply-static' ), screen: Utilities },
        { path: '/debug', title: __( 'Debugging', 'simply-static' ), hint: __( 'Trace a failed push or adjust how WordPress runs the exporter.', 'simply-static' ), screen: DebugSettings },
        { path: '/uam', title: __( 'User access', 'simply-static' ), hint: __( 'Choose the minimum WordPress role for each setting and action.', 'simply-static' ), screen: UAMSettings },
    ] },
    { menuSlug: 'simply-static-builds', label: __( 'Builds', 'simply-static' ), pages: [
        { path: '/builds', title: __( 'Builds', 'simply-static' ), hint: __( 'Publish a saved selection of pages and files together.', 'simply-static' ), screen: Builds },
    ] },
    { menuSlug: 'simply-static-forms', label: __( 'Forms', 'simply-static' ), pages: applyFilters( 'ss.dashboard.formScreens', [] ) },
    { label: __( 'Integrations', 'simply-static' ), pages: [
        { path: '/integrations', title: __( 'Integrations', 'simply-static' ), hint: __( 'Connect the plugins and services your static site uses.', 'simply-static' ), screen: IntegrationsSettings },
    ] },
    { inHeader: true, menuSlug: 'simply-static-diagnostics', label: __( 'Diagnostics', 'simply-static' ), pages: [
        { path: '/diagnostics', title: __( 'Diagnostics', 'simply-static' ), screen: Diagnostics },
    ] },
];

function getSections() {
    if ( !options.can_manage_settings || options.is_network ) return coreSections;
    // Add-ons return { path, title, hint?, screen } entries and can compose the same boxes and controls as core.
    const screens = applyFilters( 'ss.dashboard.settingsScreens', [], { SettingsSection, SaveSettingsButton, SettingsContext } );
    if ( !Array.isArray( screens ) || !screens.length ) return coreSections;
    const paths = new Set( coreSections.flatMap( group => group.pages.map( page => page.path ) ) );
    const pages = screens.filter( page => {
        if ( !page?.title || !page.screen || !/^\/[a-z0-9][a-z0-9-]*$/.test( page.path ) || paths.has( page.path ) ||
            !options.allowed_pages?.includes( page.path ) || routeFromHash( hrefFor( page.path ) ) !== page.path ) return false;
        paths.add( page.path );
        return true;
    } );
    return coreSections.map( group => group.menuSlug === 'simply-static-settings'
        ? { ...group, pages: [ ...group.pages, ...pages ] } : group );
}

function canAccess( { path }, showDeployment ) {
    if ( options.is_network ) {
        return path === '/';
    }
    if ( path === '/builds' && !options.allowed_pages?.includes( path ) ) return false;
    if ( path === '/deployment' && !showDeployment ) return false;
    return ( path !== '/diagnostics' || !!options.can_view_diagnostics ) &&
        ( !options.allowed_pages || options.allowed_pages.includes( path ) ) &&
        ( path !== '/uam' || options.uam_enabled );
}

function SettingsPage() {
    const [ sections ] = useState( getSections );
    const { passedChecks, isPro, isStarting, isRunning, lastExportEnd, isPaused, isRollbackRunning, canRunIntegration, isStudio } = useContext( SettingsContext );
    const changes = usePendingChanges( !options.is_network && options.can_manage_settings !== false, isRunning, lastExportEnd );
    const [ notificationsOpen, setNotificationsOpen ] = useState( false );
    const notificationTrigger = useRef( null );
    const [ reviewMode, setReviewMode ] = useState( null );
    const reviewTrigger = useRef( null );
    const detailedReview = options.plan === 'pro' && isPro() && changes.details;
    const locked = isStarting || isRunning || isPaused || isRollbackRunning;
    function reviewChanges( trigger ) {
        reviewTrigger.current = trigger;
        setNotificationsOpen( false );
        setReviewMode( detailedReview ? 'details' : 'summary' );
        changes.refreshIfStale();
    }
    function closeReview() {
        setReviewMode( null );
        window.requestAnimationFrame( () => {
            ( reviewTrigger.current?.isConnected ? reviewTrigger.current : notificationTrigger.current )?.focus();
        } );
    }
    const studio = isStudio();
    const showDeployment = canConfigureDeployment( studio, options.allow_studio_deployment_settings );
    const groups = sections.map( group => ( { ...group, pages: group.pages.filter( item => canAccess( item, showDeployment ) ) } ) )
        .filter( group => group.pages.length );
    const pages = groups.flatMap( group => group.pages );
    const [ route, setRoute ] = useState( () => routeFromHash() || window.localStorage.getItem( 'ss-initial-page' ) || options.initial );
    const activeRoute = route === '/deployment' && !showDeployment ? '/general' : route;
    const page = pages.find( item => item.path === activeRoute ) || pages.find( item => item.path === options.initial ) || pages[ 0 ];
    const group = groups.find( section => section.pages.includes( page ) );
    // Hash navigation changes the visible section without reloading the WordPress sidebar.
    useEffect( () => {
        for ( const link of document.querySelectorAll( '#toplevel_page_simply-static-generate .wp-submenu a' ) ) {
            const slug = new URL( link.href ).searchParams.get( 'page' );
            if ( !sections.some( section => section.menuSlug && section.menuSlug === slug ) ) continue;
            const current = group?.menuSlug === slug;
            link.parentElement.classList.toggle( 'current', current );
            link.classList.toggle( 'current', current );
            if ( current ) link.setAttribute( 'aria-current', 'page' );
            else link.removeAttribute( 'aria-current' );
        }
    }, [ group?.menuSlug ] );
    const heading = useRef( null );
    const content = useRef( null );
    const canLeave = useRef( null );
    const lastHash = useRef( window.location.hash );
    const [ hash, setHash ] = useState( window.location.hash );
    useEffect( () => {
        if ( route === '/deployment' && !showDeployment && page ) {
            const nextHash = hrefFor( page.path );
            window.history.replaceState( window.history.state, '', nextHash );
            lastHash.current = nextHash;
            setHash( nextHash );
            setRoute( page.path );
        }
    }, [ route, showDeployment, page ] );
    const [ searchVisit, setSearchVisit ] = useState( 0 );
    function navigateToResult( href ) {
        if ( window.location.hash === href ) setSearchVisit( visit => visit + 1 );
        else window.location.hash = href;
    }
    const [ missingSetting, setMissingSetting ] = useState( '' );
    const query = new URLSearchParams( hash.split( '?' )[ 1 ] );
    const section = route === '/basic-auth' && query.get( 'section' ) === 'Basic Auth' ? '' : query.get( 'section' );
    const field = query.get( 'field' );
    const integrationName = options.integrations?.[ query.get( 'integration' ) ]?.name || '';
    useEffect( () => {
        setMissingSetting( '' );
        if ( !content.current || ( !section && !field ) || page?.path !== route ) return;
        let clear;
        const frame = window.requestAnimationFrame( () => {
            const result = revealSetting( content.current, section, field );
            clear = result.clear;
            if ( !result.found ) setMissingSetting( __( field || section, 'simply-static' ) );
        } );
        return () => { window.cancelAnimationFrame( frame ); clear?.(); };
    }, [ hash, page?.path, searchVisit ] );
    const [ changingEnvironment, setChangingEnvironment ] = useState( false );

    useEffect( () => {
        const saved = window.localStorage.getItem( 'ss-initial-page' );
        if ( saved ) {
            window.localStorage.removeItem( 'ss-initial-page' );
            if ( !routeFromHash() && page?.path === saved ) {
                window.history.replaceState( window.history.state, '', hrefFor( saved ) );
            }
        }
        lastHash.current = window.location.hash;
        function onNavigate() {
            if ( window.location.hash !== lastHash.current && canLeave.current && !canLeave.current() ) {
                window.history.replaceState( window.history.state, '', window.location.pathname + window.location.search + lastHash.current );
                return;
            }
            lastHash.current = window.location.hash;
            setHash( window.location.hash );
            setRoute( routeFromHash() || options.initial );
            heading.current?.focus( { preventScroll: true } );
        }
        window.addEventListener( 'hashchange', onNavigate );
        return () => window.removeEventListener( 'hashchange', onNavigate );
    }, [] );

    const isManagementScreen = [ '/form-connections', '/form-entries', '/builds' ].includes( page?.path );
    const Screen = page?.screen;
    const hasEnvironments = !options.is_network && options.can_manage_settings && options.plan === 'pro' &&
        isPro() && canRunIntegration( 'environments' );
    const mainGroups = groups.filter( section => !section.inHeader );

    const screenId = options.is_network ? 'network-dashboard' : page?.path.slice( 1 ) || 'dashboard';
    const workspace = <div className="plugin-settings-container">
        <WorkspaceHeader navigate={ navigateToResult } groups={ groups } hasEnvironments={ hasEnvironments } reviewChanges={ reviewChanges }
            changes={ changes } notificationsOpen={ notificationsOpen } setNotificationsOpen={ setNotificationsOpen } notificationTrigger={ notificationTrigger }
            pro={ options.plan === 'pro' && isPro() } locked={ locked } isStudio={ studio }
            changingEnvironment={ changingEnvironment } onBusyChange={ setChangingEnvironment } page={ page } group={ group }>
        { pages.length > 1 && <MobileNavigation groups={ mainGroups } current={ page } /> }
        { mainGroups.length > 0 && groups.length > 1 && <nav className="ss-main-navigation" aria-label={ __( 'Simply Static sections', 'simply-static' ) }>
            { mainGroups.map( section => <a key={ section.pages[ 0 ].path } href={ hrefFor( section === group ? page.path : section.pages[ 0 ].path ) }
                aria-current={ section === group ? 'true' : undefined }>
                { section.label }
            </a> ) }
        </nav> }
        </WorkspaceHeader>
        { reviewMode && ( reviewMode === 'details'
            ? <PendingChangesModal actionsDisabled={ locked || changingEnvironment } onCleared={ changes.onCleared } onRequestClose={ closeReview } />
            : <Modal title={ __( 'Pending changes', 'simply-static' ) } className="pending-changes-modal" onRequestClose={ closeReview }>
                <ChangeSummary changes={ changes } />
                { changes.state === 'unavailable' && <button type="button" className="ss-notice-link" onClick={ changes.refresh }>{ __( 'Retry', 'simply-static' ) }</button> }
            </Modal> ) }
        <main className="plugin-settings">
            { options.pro_dashboard_update_url && <Notice status="info" isDismissible={ false }>
                { __( 'Update Simply Static Pro to manage forms and builds in this dashboard.', 'simply-static' ) }{' '}
                <a href={ options.pro_dashboard_update_url }>{ __( 'View plugin updates', 'simply-static' ) }</a>
            </Notice> }
            <div className={ page?.path === '/' && !options.is_network ? 'screen-reader-text' : 'ss-page-heading' }>
                <h1 tabIndex={ -1 } ref={ heading }>{ options.is_network ? __( 'Network dashboard', 'simply-static' ) : page?.title || __( 'Dashboard', 'simply-static' ) }</h1>
                { page?.hint && <p>{ page.hint }</p> }
            </div>
            { !isManagementScreen && passedChecks === 'no' && page?.path !== '/' && page?.path !== '/diagnostics' && !options.is_network && pages.some( item => item.path === '/diagnostics' ) &&
                <Notice status="warning" isDismissible={ false } className="diagnostics-notice">
                    { __( 'Some diagnostic checks need attention before your next push.', 'simply-static' ) }{' '}
                    <a href="#diagnostics?filter=issues">{ __( 'Review diagnostics', 'simply-static' ) }</a>
                </Notice> }
            { !isManagementScreen && options.can_manage_settings !== false && options.plan === 'pro' && !isPro() &&
                <Notice status="error" isDismissible={ false }>
                    { __( 'Simply Static Pro is installed. Check your Pro connection to use its features.', 'simply-static' ) }{' '}
                    <SettingsLink href="https://simplystatic.com/support/" placement="pro-connection-support">{ __( 'Contact Support', 'simply-static' ) }</SettingsLink>
                </Notice> }
            <fieldset disabled={ changingEnvironment }>
                { /* An explicit grid keeps nested container queries working when the sidebar disappears. */ }
                <div className={ group?.pages.length > 1 ? 'ss-settings-layout' : undefined }>
                    { group?.pages.length > 1 && <nav className="ss-section-navigation" aria-label={ group.label }>
                        <strong>{ group.label }</strong>
                        { group.pages.map( item => <a key={ item.path } href={ hrefFor( item.path ) } aria-current={ item === page ? 'page' : undefined }>
                            { item.title }
                        </a> ) }
                    </nav> }
                    <div className="ss-screen-content" ref={ content }>
                        { missingSetting && <Notice status="info" onRemove={ () => setMissingSetting( '' ) }>
                            { wp.i18n.sprintf( __( '“%s” is available with a different configuration on this screen.', 'simply-static' ), missingSetting ) }
                        </Notice> }
                        { page?.path === '/' ? <Generate changes={ changes } reviewChanges={ reviewChanges } /> : Screen && <Screen query={ query } canLeave={ canLeave } integrationName={ integrationName } failuresOnly={ query.get( 'filter' ) === 'issues' } /> }
                    </div>
                </div>
            </fieldset>
        </main>
        <footer className="ss-dashboard-footer">
            <VersionInfo />
            <div className="ss-resource-links">
                <SettingsLink href="https://docs.simplystatic.com" placement="footer-documentation">{ __( 'Documentation', 'simply-static' ) }</SettingsLink>
                <SettingsLink href="https://simplystatic.com/tutorials/" placement="footer-tutorials">{ __( 'Tutorials', 'simply-static' ) }</SettingsLink>
                { options.is_network && <SettingsLink href="https://simplystatic.com/changelogs/" placement="footer-changelog">{ __( 'Changelog', 'simply-static' ) }</SettingsLink> }
            </div>
        </footer>
    </div>;
    return <SettingsScreenContext.Provider value={ screenId }>{ workspace }</SettingsScreenContext.Provider>;
}

export default SettingsPage;
