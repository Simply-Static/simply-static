import { useContext, useEffect, useRef, useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { Notice } from '@wordpress/components';
import { SettingsContext } from '../context/SettingsContext';
import TargetField from '../components/TargetField';
import StudioIcon from '../components/StudioIcon';

const { __, sprintf } = wp.i18n;
const endpoint = '/simplystatic/v1/builds';
const blank = { name: '', parent: 0, urls: '', files: '', assets: false };
const href = id => '#builds?id=' + id;
const countColumns = [
    { key: 'assigned', label: __( 'Assigned posts', 'simply-static' ) },
    { key: 'urls', label: __( 'Additional URLs', 'simply-static' ) },
    { key: 'files', label: __( 'File paths', 'simply-static' ) },
];

async function runBuildAction( actions, id, removeFiles = false ) {
    const data = new URLSearchParams( { term_id: id, action: removeFiles ? 'delete_build' : 'apply_build' } );
    data.set( removeFiles ? 'delete_nonce' : 'nonce', removeFiles ? actions.remove : actions.push );
    const response = await fetch( actions.url, { method: 'POST', body: data, credentials: 'same-origin' } );
    const result = await response.json();
    if ( !response.ok || !result.success ) throw new Error( result?.data?.message || __( 'The build action could not be completed.', 'simply-static' ) );
    return { status: 200 };
}

function BuildEditor( { id, items, actions, locked, canLeave, finish } ) {
    const creating = id === 'new';
    const [ original, setOriginal ] = useState( creating ? blank : null );
    const [ form, setForm ] = useState( original );
    const [ drafts, setDrafts ] = useState( { urls: '', files: '' } );
    const [ error, setError ] = useState( '' );
    const [ busy, setBusy ] = useState( '' );
    const working = useRef( false );
    const mounted = useRef( true );
    const dirty = form && ( JSON.stringify( form ) !== JSON.stringify( original ) || drafts.urls || drafts.files );
    const update = ( key, value ) => setForm( current => ( { ...current, [ key ]: value } ) );

    useEffect( () => {
        mounted.current = true;
        const controller = new AbortController();
        if ( !creating ) apiFetch( { path: endpoint + '/' + id, signal: controller.signal } )
            .then( item => { if ( mounted.current ) { setForm( item ); setOriginal( item ); } } )
            .catch( e => { if ( mounted.current ) setError( e.message ); } );
        return () => { mounted.current = false; controller.abort(); };
    }, [ id ] );
    useEffect( () => {
        canLeave.current = () => !working.current && ( !dirty || window.confirm( __( 'Leave without saving your build changes?', 'simply-static' ) ) );
        const warn = e => { if ( dirty || working.current ) { e.preventDefault(); e.returnValue = ''; } };
        window.addEventListener( 'beforeunload', warn );
        return () => { canLeave.current = null; window.removeEventListener( 'beforeunload', warn ); };
    }, [ dirty, canLeave ] );

    async function perform( action ) {
        if ( working.current ) return;
        if ( action === 'save' && ( drafts.urls.trim() || drafts.files.trim() ) ) {
            setError( __( 'Add the value in the search field or clear it before saving.', 'simply-static' ) );
            document.getElementById( drafts.urls.trim() ? 'ss-build-urls' : 'ss-build-files' )?.focus();
            return;
        }
        const confirmText = action === 'delete' ? __( 'Delete the saved build “%s” and its post assignments? Published files will stay on the static site.', 'simply-static' ) :
            __( 'Delete the published files for “%s” from the static site? This cannot be undone.', 'simply-static' );
        if ( action !== 'save' && !window.confirm( sprintf( confirmText, original.name ) ) ) return;
        working.current = true;
        setBusy( action );
        setError( '' );
        try {
            if ( action === 'files' ) {
                await runBuildAction( actions, id, true );
            } else {
                await apiFetch( { path: endpoint + ( creating ? '' : '/' + id ), method: action === 'save' ? 'POST' : 'DELETE',
                    data: action === 'save' ? form : { revision: original.revision } } );
            }
            if ( mounted.current ) {
                canLeave.current = null;
                finish( action === 'save' ? __( 'Build saved.', 'simply-static' ) : action === 'delete' ? __( 'Build deleted.', 'simply-static' ) : __( 'Published files deleted.', 'simply-static' ) );
            }
        } catch ( e ) {
            if ( mounted.current ) setError( e.message || __( 'The build action could not be completed.', 'simply-static' ) );
        } finally {
            working.current = false;
            if ( mounted.current ) setBusy( '' );
        }
    }

    const byId = new Map( items.map( row => [ row.id, row ] ) );
    const parents = items.filter( row => {
        const seen = new Set();
        while ( row ) {
            if ( row.id === Number( id ) || seen.has( row.id ) ) return false;
            seen.add( row.id );
            row = byId.get( row.parent );
        }
        return true;
    } );
    return <div className="ss-build-editor">
        <a className="ss-build-back" href="#builds">← { __( 'All builds', 'simply-static' ) }</a>
        { error && <Notice status="error" isDismissible={ false }>{ error }</Notice> }
        { form ? <form className="ss-panel" onSubmit={ e => { e.preventDefault(); perform( 'save' ); } }>
            <fieldset disabled={ !!busy }>
                <header className="ss-build-editor-header"><h2>{ creating ? __( 'Create build', 'simply-static' ) : __( 'Edit build', 'simply-static' ) }</h2>
                    <button className="ss-build-button primary" type="submit" disabled={ !form.name.trim() }>{ busy === 'save' ? __( 'Saving…', 'simply-static' ) : __( 'Save build', 'simply-static' ) }</button>
                </header>
                <div className="ss-build-identity">
                    <label>{ __( 'Build name', 'simply-static' ) }<input required value={ form.name } onChange={ e => update( 'name', e.target.value ) } /></label>
                    { !!parents.length && <label>{ __( 'Parent build', 'simply-static' ) }<select value={ form.parent } onChange={ e => update( 'parent', Number( e.target.value ) ) }>
                        <option value={ 0 }>{ __( 'None', 'simply-static' ) }</option>{ parents.map( row => <option key={ row.id } value={ row.id }>{ row.name }</option> ) }
                    </select></label> }
                </div>
                <div className="ss-build-scopes">{ [ [ 'urls', __( 'Additional URLs', 'simply-static' ) ], [ 'files', __( 'Files and directories', 'simply-static' ) ] ].map( ( [ key, label ] ) =>
                    <TargetField key={ key } id={ 'ss-build-' + key } kind={ key } endpoint={ endpoint + '/suggestions' } label={ label } value={ form[key] } draft={ drafts[key] }
                        onChange={ value => update( key, value ) } setDraft={ value => setDrafts( current => ( { ...current, [key]: value } ) ) } /> ) }</div>
                <label className="ss-build-assets"><input type="checkbox" checked={ form.assets } onChange={ e => update( 'assets', e.target.checked ) } />
                    <span><strong>{ __( 'Include page assets', 'simply-static' ) }</strong><small>{ __( 'Push stylesheets, scripts, and images referenced by these pages.', 'simply-static' ) }</small></span>
                </label>
                { !creating && <footer className="ss-build-danger">
                    <button type="button" className="ss-build-button danger" disabled={ locked } onClick={ () => perform( 'delete' ) }>{ __( 'Delete build', 'simply-static' ) }</button>
                    { actions?.remove && <button type="button" className="ss-build-button danger" disabled={ locked || !!dirty } onClick={ () => perform( 'files' ) }>{ __( 'Delete published files', 'simply-static' ) }</button> }
                </footer> }
            </fieldset>
        </form> : !error && <p role="status">{ __( 'Loading build…', 'simply-static' ) }</p> }
    </div>;
}

export default function Builds( { query, canLeave } ) {
    const { setBuilds, startPush, isRunning, isPaused, isStarting, isRollbackRunning } = useContext( SettingsContext );
    const locked = isRunning || isPaused || isStarting || isRollbackRunning;
    const [ result, setResult ] = useState( null );
    const [ search, setSearch ] = useState( '' );
    const [ page, setPage ] = useState( 1 );
    const [ revision, reload ] = useState( 0 );
    const [ error, setError ] = useState( '' );
    const [ notice, setNotice ] = useState( '' );
    const [ pushing, setPushing ] = useState( 0 );
    const active = useRef( false );
    const id = query.get( 'id' );
    useEffect( () => {
        const controller = new AbortController();
        setError( '' );
        apiFetch( { path: endpoint, signal: controller.signal } ).then( data => {
            if ( controller.signal.aborted ) return;
            setResult( data );
            setBuilds( Object.fromEntries( data.items.map( row => [ row.id, row.name ] ) ) );
        } ).catch( e => { if ( !controller.signal.aborted ) setError( e.message || __( 'Could not load builds.', 'simply-static' ) ); } );
        return () => controller.abort();
    }, [ revision ] );

    async function push( row ) {
        if ( active.current || locked ) return;
        active.current = true;
        setPushing( row.id );
        setError( '' );
        setNotice( '' );
        try {
            const start = () => runBuildAction( result.actions, row.id );
            if ( options.can_generate === false ) await start();
            else await startPush( { type: String( row.id ) }, start );
            setNotice( sprintf( __( 'Push started for “%s”.', 'simply-static' ), row.name ) );
        } catch ( e ) {
            setError( e.message || __( 'The build action could not be completed.', 'simply-static' ) );
        } finally {
            active.current = false;
            setPushing( 0 );
        }
    }

    const editing = id === 'new' || /^[1-9]\d*$/.test( id );
    const rows = ( result?.items || [] ).filter( row => row.name.toLocaleLowerCase().includes( search.trim().toLocaleLowerCase() ) );
    const pages = Math.max( 1, Math.ceil( rows.length / 20 ) );
    const current = Math.min( page, pages );
    return <div className="ss-build-workspace">
        { error && <Notice status="error" isDismissible={ false }>{ error } <button type="button" className="ss-build-link" onClick={ () => reload( n => n + 1 ) }>{ __( 'Retry', 'simply-static' ) }</button></Notice> }
        { editing && result ? <BuildEditor key={ id } id={ id } items={ result.items } actions={ result.actions } locked={ locked } canLeave={ canLeave } finish={ message => {
            setNotice( message ); reload( n => n + 1 ); window.location.hash = '#builds';
        } } /> : <>
            { notice && <Notice status="success" onRemove={ () => setNotice( '' ) }>{ notice }</Notice> }
            <section className="ss-panel ss-data-table ss-build-table">
                <div className="ss-table-toolbar"><label className="ss-log-search"><StudioIcon name="search" /><span className="screen-reader-text">{ __( 'Search builds', 'simply-static' ) }</span>
                    <input type="search" placeholder={ __( 'Search builds…', 'simply-static' ) } value={ search } onChange={ e => { setPage( 1 ); setSearch( e.target.value ); } } /></label>
                    <a className="ss-build-button primary" href={ href( 'new' ) }><StudioIcon name="add" />{ __( 'Create build', 'simply-static' ) }</a></div>
                { !result && !error && <p className="ss-build-empty" role="status">{ __( 'Loading builds…', 'simply-static' ) }</p> }
                { result && ( rows.length ? <table><thead><tr>
                    <th scope="col">{ __( 'Build name', 'simply-static' ) }</th>
                    { countColumns.map( column => <th key={ column.key } scope="col" className="ss-build-count">{ column.label }</th> ) }
                    <th scope="col" className="ss-build-actions-heading">{ __( 'Actions', 'simply-static' ) }</th>
                </tr></thead>
                    <tbody>{ rows.slice( ( current - 1 ) * 20, current * 20 ).map( row => <tr key={ row.id }>
                        <th scope="row"><a id={ 'ss-build-name-' + row.id } className="ss-build-name" href={ href( row.id ) }>{ row.name }</a></th>
                        { countColumns.map( column => <td key={ column.key } className="ss-build-count" data-label={ column.label }>{ row[ column.key ] }</td> ) }
                        <td><div className="ss-build-actions"><a href={ href( row.id ) } className="ss-build-button" aria-describedby={ 'ss-build-name-' + row.id }>
                            <StudioIcon name="edit" />{ __( 'Edit', 'simply-static' ) }</a>
                            { result.actions && <button type="button" className="ss-build-button ss-build-push" disabled={ !!pushing || locked }
                                aria-describedby={ 'ss-build-name-' + row.id } onClick={ () => push( row ) }>
                                <StudioIcon name="publish" />{ pushing === row.id ? __( 'Starting push…', 'simply-static' ) : __( 'Push', 'simply-static' ) }</button> }</div></td>
                    </tr> ) }</tbody></table> : <div className="ss-build-empty"><h2>{ search ? __( 'No matching builds', 'simply-static' ) : __( 'Create your first build', 'simply-static' ) }</h2>
                        <p>{ search ? __( 'Try a different build name.', 'simply-static' ) : __( 'Group the pages and files you publish together. You can also assign posts to a build from the WordPress editor.', 'simply-static' ) }</p></div> ) }
                { pages > 1 && <nav className="ss-table-footer" aria-label={ __( 'Build pages', 'simply-static' ) }>
                    <button className="ss-build-button" type="button" disabled={ current <= 1 } onClick={ () => setPage( current - 1 ) }>{ __( 'Previous', 'simply-static' ) }</button>
                    <span>{ sprintf( __( 'Page %1$d of %2$d', 'simply-static' ), current, pages ) }</span>
                    <button className="ss-build-button" type="button" disabled={ current >= pages } onClick={ () => setPage( current + 1 ) }>{ __( 'Next', 'simply-static' ) }</button>
                </nav> }
            </section>
        </> }
    </div>;
}
