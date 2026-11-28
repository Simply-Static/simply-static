import StudioIcon from './StudioIcon';
import apiFetch from '@wordpress/api-fetch';
import { Button, Notice, SelectControl, TextControl } from '@wordpress/components';
import { useEffect, useRef, useState } from '@wordpress/element';

const { __, sprintf } = wp.i18n;

export default function EnvironmentSwitcher( { isRunning, isStudio, onBusyChange } ) {
    const [ environments, setEnvironments ] = useState( options.environments || {} );
    const [ current, setCurrent ] = useState( options.current_environment || '' );
    const [ creating, setCreating ] = useState( false );
    const [ name, setName ] = useState( '' );
    const [ loading, setLoading ] = useState( !options.environments );
    const [ busy, setBusy ] = useState( false );
    const [ error, setError ] = useState( '' );
    const disclosure = useRef( null );
    const locked = isRunning || busy || loading;

    useEffect( () => {
        let active = true;
        function apply( response ) {
            setEnvironments( response.environments || {} );
            setCurrent( response.current_environment || '' );
        }
        function renamed( event ) {
            if ( event.detail?.environments ) apply( event.detail );
        }
        if ( !options.environments ) {
            apiFetch( { path: '/simplystatic/v1/environment' } ).then( response => {
                if ( active ) apply( response );
            } ).catch( () => {
                if ( active ) setError( __( 'Could not load environments.', 'simply-static' ) );
            } ).finally( () => { if ( active ) setLoading( false ); } );
        }
        function onPointerDown( event ) {
            if ( !disclosure.current?.contains( event.target ) && !event.target.closest( '[role="dialog"]' ) ) {
                disclosure.current.open = false;
            }
        }
        document.addEventListener( 'ssp:environments-updated', renamed );
        document.addEventListener( 'pointerdown', onPointerDown );
        return () => {
            active = false;
            document.removeEventListener( 'ssp:environments-updated', renamed );
            document.removeEventListener( 'pointerdown', onPointerDown );
        };
    }, [] );

    async function changeEnvironment( method, data ) {
        if ( locked ) return;
        setBusy( true );
        onBusyChange( true );
        setError( '' );
        try {
            await apiFetch( { path: '/simplystatic/v1/environment', method, data } );
            // The PHP bootstrap includes environment-specific settings, links and capabilities.
            window.location.reload();
        } catch ( failure ) {
            setError( failure.message || __( 'Could not update the environment.', 'simply-static' ) );
            setBusy( false );
            onBusyChange( false );
        }
    }

    function remove() {
        if ( window.confirm( sprintf( __( 'Delete the environment “%s”?', 'simply-static' ), environments[ current ] ) ) ) {
            changeEnvironment( 'DELETE', { version: current } );
        }
    }

    return <details className="environment-container plugin-nav" ref={ disclosure } onKeyDown={ event => {
        if ( event.key === 'Escape' ) {
            disclosure.current.open = false;
            disclosure.current.querySelector( 'summary' ).focus();
        }
    } }>
        <summary title={ __( 'Switch environment', 'simply-static' ) }>
            <StudioIcon name="environment" />
            <span>{ environments[ current ] || __( 'Environments', 'simply-static' ) }</span><StudioIcon name="down" />
        </summary>
        <div className="ss-header-popover">
            <fieldset disabled={ locked }>
                { Object.keys( environments ).length > 0 && <>
                    <SelectControl label={ __( 'Environment', 'simply-static' ) } value={ current } disabled={ locked }
                        onChange={ version => changeEnvironment( 'PUT', { version } ) } __next40pxDefaultSize __nextHasNoMarginBottom>
                        { !current && <option value="">{ __( 'Choose an environment', 'simply-static' ) }</option> }
                        { Object.entries( environments ).map( ( [ value, label ] ) => <option key={ value } value={ value }>{ label }</option> ) }
                    </SelectControl>
                    <div className="ss-environment-actions">
                        <Button className="environment-delete-button" icon={ <StudioIcon name="delete" /> } disabled={ locked || !current }
                            label={ __( 'Delete selected environment', 'simply-static' ) } onClick={ remove } />
                    </div>
                </> }
                <div className="environment-extension-slot" data-ss-environment-sidebar-slot></div>
                { isStudio ? <p>{ __( 'Manage environments in your Static Studio dashboard.', 'simply-static' ) }</p> :
                    creating ? <form onSubmit={ event => {
                        event.preventDefault();
                        if ( name.trim() ) changeEnvironment( 'POST', { title: name.trim() } );
                    } }>
                        <TextControl label={ __( 'Environment name', 'simply-static' ) } value={ name } onChange={ setName }
                            help={ __( 'Starts with the current configuration.', 'simply-static' ) } autoFocus __next40pxDefaultSize __nextHasNoMarginBottom />
                        <Button variant="primary" type="submit" disabled={ locked || !name.trim() }>{ __( 'Create', 'simply-static' ) }</Button>
                        <Button variant="tertiary" onClick={ () => setCreating( false ) }>{ __( 'Cancel', 'simply-static' ) }</Button>
                    </form> :
                    <Button variant="secondary" icon={ <StudioIcon name="add" /> } onClick={ () => setCreating( true ) } disabled={ locked }>
                        { __( 'Create an environment', 'simply-static' ) }
                    </Button> }
            </fieldset>
            { busy && <p role="status">{ __( 'Updating environment…', 'simply-static' ) }</p> }
            { error && <Notice status="error" isDismissible={ false }>{ error }</Notice> }
        </div>
    </details>;
}
