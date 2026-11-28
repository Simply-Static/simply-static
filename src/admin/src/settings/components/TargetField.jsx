import apiFetch from '@wordpress/api-fetch';
import { useEffect, useRef, useState } from '@wordpress/element';
import StudioIcon from './StudioIcon';

const { __, sprintf } = wp.i18n;

export default function TargetField( { id, kind, label, value: storedValue, onChange, draft: externalDraft, setDraft: setExternalDraft,
    help, placeholder, regexExample, disabled = false, endpoint = '/simplystatic/v1/settings/target-suggestions', choices } ) {
    const [ localDraft, setLocalDraft ] = useState( '' );
    const draft = externalDraft ?? localDraft;
    const setDraft = setExternalDraft || setLocalDraft;
    const [ regexMode, setRegexMode ] = useState( false );
    const value = Array.isArray( storedValue ) ? storedValue.join( '\n' ) : storedValue || '';
    const asset = [ 'styles', 'scripts', 'assets' ].includes( kind );
    const files = kind === 'files';
    const [ bulk, setBulk ] = useState( false );
    const [ focused, setFocused ] = useState( false );
    const [ matches, setMatches ] = useState( [] );
    const [ lookup, setLookup ] = useState( '' );
    const [ active, setActive ] = useState( -1 );
    const input = useRef( null );
    const query = draft.trim();
    const lines = value.split( /\r?\n/ );
    const selected = lines.filter( line => line.trim() );
    const open = !bulk && !disabled && !regexMode && focused && query.length >= ( choices ? 1 : 2 );
    const hint = help || ( files ? __( 'Find a media file or its folder, or enter a file or directory path.', 'simply-static' )
        : __( 'Find a published page or enter a URL. Wildcard patterns are supported.', 'simply-static' ) );
    const prompt = regexMode ? regexExample : choices ? __( 'Find a page…', 'simply-static' ) : asset ? __( 'Find an exported asset or enter a pattern…', 'simply-static' ) :
        files ? __( 'Search media or enter a path…', 'simply-static' ) : __( 'Search pages or enter a URL…', 'simply-static' );

    useEffect( () => {
        setMatches( [] );
        setActive( -1 );
        setLookup( '' );
        if ( !open ) return;
        if ( choices ) {
            const available = choices.filter( item => !selected.includes( item.value ) &&
                (item.label.toLowerCase().includes(query.toLowerCase()) || item.value === query) ).slice(0, 12);
            setMatches( available );
            if ( !available.length ) setLookup( __( 'No matching pages.', 'simply-static' ) );
            return;
        }
        const controller = new AbortController();
        const timer = setTimeout( async () => {
            try {
                const found = await apiFetch( { path: endpoint + '?' + new URLSearchParams( { kind, search: query } ), signal: controller.signal } );
                if ( !controller.signal.aborted ) {
                    const available = found.filter( item => !selected.includes( item.value ) );
                    setMatches( available );
                    setLookup( available.length ? '' : __( 'No suggestions found. You can add your own value.', 'simply-static' ) );
                }
            } catch {
                if ( !controller.signal.aborted ) setLookup( __( 'Suggestions are unavailable. You can still enter a value.', 'simply-static' ) );
            }
        }, 220 );
        return () => { clearTimeout( timer ); controller.abort(); };
    }, [ open, query, kind, value, choices, endpoint ] );

    function append( additions ) {
        const existing = new Set( selected.map( line => line.trim() ) );
        const unique = [];
        for ( const entry of additions ) {
            const text = entry.trim();
            if ( text && ( !choices || choices.some( item => item.value === text ) ) && !existing.has( text ) ) { existing.add( text ); unique.push( text ); }
        }
        if ( unique.length ) onChange( [ value.replace( /[\r\n]+$/, '' ), ...unique ].filter( Boolean ).join( '\n' ) );
        input.current?.setCustomValidity( '' );
        setDraft( '' );
        input.current?.focus();
    }
    function keyDown( event ) {
        if ( event.nativeEvent.isComposing ) return;
        if ( event.key === 'Escape' ) { setFocused( false ); return; }
        if ( event.key === 'Enter' ) {
            event.preventDefault();
            if ( query && ( !choices || matches.length ) ) append( [ open && matches[active] ? matches[active].value : choices ? matches[0].value : draft ] );
        }
        if ( matches.length && [ 'ArrowDown', 'ArrowUp' ].includes( event.key ) ) {
            event.preventDefault();
            const next = event.key === 'ArrowDown' ? Math.min( active + 1, matches.length - 1 ) : Math.max( 0, active - 1 );
            setActive( next );
            document.getElementById( id + '-option-' + next )?.scrollIntoView( { block: 'nearest' } );
        }
    }
    return <section className="ss-build-targets" aria-labelledby={ id + '-label' }>
        <div className="ss-build-field-title">
            <label id={ id + '-label' } htmlFor={ id }><StudioIcon name={ files ? 'attachment' : 'link' } />{ label }</label>
            <div className="ss-target-modes">
                { regexExample && !bulk && <button type="button" className="ss-build-link" disabled={ disabled } aria-pressed={ regexMode }
                    onClick={ () => { setRegexMode( !regexMode ); input.current?.focus(); } }>{ __( 'Regex', 'simply-static' ) }</button> }
                { !choices && <button type="button" className="ss-build-link" disabled={ disabled } onClick={ () => {
                    if ( !bulk && query ) append( [ draft ] );
                    setBulk( !bulk );
                } }>{ bulk ? __( 'Use suggestions', 'simply-static' ) : __( 'Edit as text', 'simply-static' ) }</button> }
            </div>
        </div>
        <p id={ id + '-help' }>{ regexMode && !bulk ? sprintf( __( 'Enter a regular expression with its delimiters and optional flags, for example %s.', 'simply-static' ), regexExample ) : hint }</p>
        { bulk ? <div className="ss-build-bulk"><span>{ __( 'One per line', 'simply-static' ) }</span>
            <textarea id={ id } aria-describedby={ id + '-help' } disabled={ disabled } placeholder={ placeholder } rows={ 5 } value={ value } onChange={ e => onChange( e.target.value ) } />
        </div> : <>
            <div className="ss-build-composer" onBlur={ event => {
                if ( !event.currentTarget.contains( event.relatedTarget ) ) setFocused( false );
            } }>
                <div className="ss-build-lookup">
                    <StudioIcon name="search" />
                    <input ref={ input } disabled={ disabled } data-pending-target={ query ? true : undefined } role="combobox" id={ id } aria-label={ label } aria-describedby={ id + '-help' }
                        aria-autocomplete="list" aria-expanded={ open && matches.length > 0 }
                        aria-controls={ id + '-options' } aria-activedescendant={ open && matches[active] ? id + '-option-' + active : undefined }
                        autoComplete="off" placeholder={ prompt }
                        value={ draft } onFocus={ () => setFocused( true ) }
                        onChange={ event => { event.target.setCustomValidity( '' ); setFocused( true ); setDraft( event.target.value ); } } onKeyDown={ keyDown }
                        onPaste={ e => { const text = e.clipboardData.getData( 'text' ); if ( !choices && /[\r\n]/.test( text ) ) { e.preventDefault(); append( text.split( /\r?\n/ ) ); } } } />
                    <ul role="listbox" id={ id + '-options' } aria-label={ label } hidden={ !open || !matches.length }>
                        { matches.map( ( row, i ) => <li key={ row.value } role="option" id={ id + '-option-' + i }
                            aria-selected={ i === active } onMouseDown={ e => e.preventDefault() } onClick={ () => append( [ row.value ] ) }>
                            <strong>{ row.label }</strong>{ !choices && <small>{ row.value }</small> }
                        </li> ) }
                    </ul>
                </div>
                <button type="button" className="ss-build-button" disabled={ disabled || !query || (choices && !matches.length) } onMouseDown={ e => e.preventDefault() } onClick={ () => append( [ choices ? matches[Math.max(0,active)].value : draft ] ) }>{ __( 'Add', 'simply-static' ) }</button>
            </div>
            { open && lookup && <p role="status">{ lookup }</p> }
            { !!selected.length && <ul className="ss-build-values">{ lines.map( ( line, index ) => line.trim() && <li key={ index }>
                <span>{ choices?.find( item => item.value === line )?.label || line }</span><button disabled={ disabled } type="button" aria-label={ sprintf( __( 'Remove %s', 'simply-static' ), line ) }
                    onClick={ () => onChange( lines.filter( ( _, i ) => i !== index ).join( '\n' ) ) }><StudioIcon name="close" /></button>
            </li> ) }</ul> }
        </> }
    </section>;
}
