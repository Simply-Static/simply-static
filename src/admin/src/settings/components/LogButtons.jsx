import { Button, Notice } from '@wordpress/components';
import apiFetch from '@wordpress/api-fetch';
import { useState } from '@wordpress/element';
import { parseActionResponse } from '../context/SettingsContext';

const { __ } = wp.i18n;

export default function LogButtons() {
    const [ status, setStatus ] = useState( '' );

    async function clear() {
        setStatus( 'clearing' );
        try {
            const response = await apiFetch( { path: '/simplystatic/v1/delete-log', method: 'POST' } );
            parseActionResponse( response );
            setStatus( 'cleared' );
        } catch {
            setStatus( 'error' );
        }
    }

    return <>
        <Button variant="primary" href={ options.log_file } download>{ __( 'Download Log', 'simply-static' ) }</Button>
        { options.can_view_activity_log && <Button variant="tertiary" onClick={ clear } disabled={ status === 'clearing' }>
            { __( 'Clear Log', 'simply-static' ) }
        </Button> }
        { status === 'cleared' && <Notice status="success" onRemove={ () => setStatus( '' ) }>{ __( 'Log file cleared.', 'simply-static' ) }</Notice> }
        { status === 'error' && <Notice status="error" onRemove={ () => setStatus( '' ) }>{ __( 'Could not clear the log file.', 'simply-static' ) }</Notice> }
    </>;
}
