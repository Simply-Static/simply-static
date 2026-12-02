import SaveSettingsButton from "../components/SaveSettingsButton";
import { useContext, useEffect, useState } from '@wordpress/element';
import { SettingsContext } from '../context/SettingsContext';
import Integration from '../components/Integration';

const { __ } = wp.i18n;

export default function IntegrationsSettings( { integrationName = '' } ) {
    const { settings, updateSetting, maybeQueueIntegration } = useContext( SettingsContext );
    const [ search, setSearch ] = useState( integrationName );
    const [ category, setCategory ] = useState( 'all' );
    const categories = [
        [ 'all', __( 'All', 'simply-static' ) ], [ 'core', __( 'Core', 'simply-static' ) ],
        [ 'headless', __( 'Headless', 'simply-static' ) ], [ 'static', __( 'Static', 'simply-static' ) ],
    ];
    useEffect( () => { setSearch( integrationName ); setCategory( 'all' ); }, [ integrationName ] );
    const query = search.trim().toLocaleLowerCase();
    const matches = Object.values( options.integrations ).filter( integration => !( integration.hidden ?? integration.always_active ) &&
        ( category === 'all' || integration.category === category ) &&
        [ integration.name, integration.id, integration.description ].some( text => text?.toLocaleLowerCase().includes( query ) ) );
    const groups = [
        { title: __( 'Available integrations', 'simply-static' ), items: matches.filter( item => item.can_run ) },
        { title: __( 'Additional integrations', 'simply-static' ), items: matches.filter( item => !item.can_run ) },
    ];

    function toggleIntegration( id, enable ) {
        const selected = Array.isArray( settings.integrations ) ? settings.integrations : [];
        updateSetting( 'integrations', enable ? [ ...new Set( [ ...selected, id ] ) ] : selected.filter( item => item !== id ) );
        maybeQueueIntegration( id );
    }

    return <div className="inner-settings">
        <div className="ss-integration-filters">
            <label className="screen-reader-text" htmlFor="ss-integration-search">{ __( 'Find an integration', 'simply-static' ) }</label>
            <input id="ss-integration-search" type="search" value={ search } placeholder={ __( 'Find an integration…', 'simply-static' ) }
                onChange={ event => setSearch( event.target.value ) } />
            <div className="ss-segmented" role="group" aria-label={ __( 'Integration type', 'simply-static' ) }>
                { categories.map( ([ key, label ]) => <button type="button" key={ key } aria-pressed={ category === key }
                    onClick={ () => setCategory( key ) }>{ label }</button> ) }
            </div>
        </div>
        { category === 'headless' && <p className="ss-filter-hint">{ __( 'These integrations need WordPress to stay online to handle requests from visitors.', 'simply-static' ) }</p> }
        { groups.filter( group => group.items.length ).map( group => <section className="ss-workspace-group ss-integration-group" key={ group.title }>
            <h2>{ group.title }</h2>
            <div className="ss-workspace-rows">
                { group.items.map( item => <Integration key={ item.id } integration={ item } settings={ settings } toggleIntegration={ toggleIntegration } /> ) }
            </div>
        </section> ) }
        { !matches.length && <p role="status">{ __( 'No integrations found.', 'simply-static' ) }</p> }
        <div className="save-settings">
            <SaveSettingsButton onSaved={ ( { shouldReload } ) => {
                if ( shouldReload ) {
                    window.location.hash = 'integrations';
                    window.location.reload();
                }
            } } />
        </div>
    </div>;
}
