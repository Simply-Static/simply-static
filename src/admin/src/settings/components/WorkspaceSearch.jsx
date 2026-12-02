import StudioIcon from './StudioIcon';
import { useEffect, useRef, useState } from '@wordpress/element';
import { Modal } from '@wordpress/components';
import { Box, Flex } from '@chakra-ui/react';
import { hrefFor } from '../utils/navigation';

const { __ } = wp.i18n;

// Webpack builds this catalog from the labels in the settings screens, including conditional fields.
const fieldIndex = typeof SS_SETTINGS_INDEX === 'undefined' ? {} : SS_SETTINGS_INDEX;

export function searchWorkspace( groups, query, index = fieldIndex ) {
    const normalize = text => text.toLocaleLowerCase().normalize( 'NFD' ).replace( /[\u0300-\u036f]/g, '' );
    const words = normalize( query.trim() ).split( /\s+/ ).filter( Boolean );
    const results = [];
    function add( page, label, context, params = {}, keywords = '' ) {
        const primary = normalize( label );
        const haystack = normalize( [ label, ...context, keywords ].join( ' ' ) );
        if ( !words.every( word => haystack.includes( word ) ) ) return;
        const rank = primary === words.join( ' ' ) ? 0 : words.every( word => primary.includes( word ) ) ? 1 : 2;
        const search = new URLSearchParams( params ).toString();
        const href = hrefFor( page.path ) + ( search ? '?' + search : '' );
        results.push( { label, context: context.join( ' › ' ), href, rank } );
    }
    for ( const group of groups ) {
        for ( const page of group.pages ) {
            add( page, page.title, [ group.label ], {}, [ page.hint, page.keywords ].join( ' ' ) );
            if ( !words.length ) continue;
            for ( const [ section, ...fields ] of index[ page.path ] || [] ) {
                const path = [ page.title ];
                if ( section ) {
                    add( page, __( section, 'simply-static' ), path, { section } );
                    path.push( __( section, 'simply-static' ) );
                }
                for ( const field of fields ) add( page, __( field, 'simply-static' ), path, { section, field } );
            }
            if ( page.path === '/integrations' ) {
                for ( const item of Object.values( options.integrations || {} ) ) {
                    if ( !( item.hidden ?? item.always_active ) ) add( page, item.name || item.id, [ page.title ], { integration: item.id } );
                }
            }
        }
    }
    return results.sort( ( a, b ) => a.rank - b.rank );
}

export function WorkspaceSearch( { groups, close, navigate } ) {
    const [ query, setQuery ] = useState( '' );
    const [ active, setActive ] = useState( 0 );
    const results = searchWorkspace( groups, query ).slice( 0, 30 );
    const input = useRef( null );
    useEffect( () => { input.current?.focus(); }, [] );
    useEffect( () => { document.getElementById( 'ss-result-' + active )?.scrollIntoView?.( { block: 'nearest' } ); }, [ active ] );

    function onKeyDown( event ) {
        if ( !results.length ) return;
        if ( event.key === 'Enter' ) {
            event.preventDefault();
            close();
            navigate( results[ active ].href );
        } else if ( event.key === 'ArrowDown' || event.key === 'ArrowUp' ) {
            event.preventDefault();
            const direction = event.key === 'ArrowDown' ? 1 : -1;
            setActive( ( active + direction + results.length ) % results.length );
        }
    }

    return <Modal title={ __( 'Search settings', 'simply-static' ) } className="ss-workspace-search-modal" onRequestClose={ close }>
        <Flex className="ss-finder-input" align="center" gap="10px">
            <StudioIcon name="search" aria-hidden="true" />
            <input ref={ input } type="search" role="combobox" aria-label={ __( 'Search settings', 'simply-static' ) }
                aria-autocomplete="list" aria-expanded="true" aria-controls="ss-finder-results"
                aria-activedescendant={ results.length ? 'ss-result-' + active : undefined }
                value={ query } onChange={ event => { setQuery( event.target.value ); setActive( 0 ); } }
                onKeyDown={ onKeyDown } placeholder={ __( 'Search settings, tools and integrations…', 'simply-static' ) } />
        </Flex>
        <Box id="ss-finder-results" role="listbox" aria-label={ __( 'Search results', 'simply-static' ) }>
            { results.map( ( result, i ) => <a role="option" id={ 'ss-result-' + i } href={ result.href } key={ result.href }
                tabIndex={ -1 } aria-selected={ i === active } onMouseMove={ () => setActive( i ) } onClick={ event => {
                    if ( event.metaKey || event.ctrlKey || event.altKey || event.shiftKey ) return;
                    event.preventDefault();
                    close();
                    navigate( result.href );
                } }>
                <span><strong>{ result.label }</strong>{ result.context !== result.label && <small>{ result.context }</small> }</span>
                <span aria-hidden="true">↗</span>
            </a> ) }
        </Box>
        { !results.length && <p role="status">{ __( 'No matching settings. Try another search.', 'simply-static' ) }</p> }
    </Modal>;
}

// Follow a search result only after the destination screen has rendered.
export function revealSetting( root, section, field ) {
    const normalize = value => ( value || '' ).replace( /\s+/g, ' ' ).trim().toLocaleLowerCase();
    const match = ( scope, selectors, name ) => Array.from( scope.querySelectorAll( selectors ) )
        .find( el => normalize( el.textContent ) === normalize( __( name, 'simply-static' ) ) );
    const heading = section && match( root, '[data-ss-section-title],summary,.chakra-card__header b,.components-card__header b,.chakra-card__header strong', section );
    const panel = heading && heading.closest( 'details,.chakra-card,.components-card' );
    const label = field && ( !section || panel ) && match( panel || root, 'label,legend,.components-base-control__label', field );
    const target = label || heading;
    if ( !target ) return { found: false };
    for ( let node = target.closest( 'details' ); node; node = node.parentElement?.closest( 'details' ) ) {
        node.open = true;
    }
    const row = label?.closest?.( '.components-base-control,.components-form-token-field' ) || target;
    row.classList.add( 'ss-found-setting' );
    const control = label?.control;
    if ( control && !control.disabled ) control.focus( { preventScroll: true } );
    else {
        const focusTarget = target.closest( 'summary' ) || target;
        if ( focusTarget.tagName !== 'SUMMARY' ) focusTarget.tabIndex = -1;
        focusTarget.focus( { preventScroll: true } );
    }
    row.scrollIntoView?.( { block: 'center' } );
    return { found: !field || !!label, clear: () => row.classList.remove( 'ss-found-setting' ) };
}
