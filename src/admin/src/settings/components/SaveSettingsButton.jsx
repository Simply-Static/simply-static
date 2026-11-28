import { Button } from '@wordpress/components';
import { useContext, useEffect, useRef, useState } from '@wordpress/element';
import { SettingsContext } from '../context/SettingsContext';

const { __ } = wp.i18n;

export default function SaveSettingsButton( { onSaved, disabled = false } ) {
    const { saveSettings } = useContext( SettingsContext );
    const [ status, setStatus ] = useState( '' );
    const [ errorMessage, setErrorMessage ] = useState( '' );
    const mounted = useRef( false );

    useEffect( () => {
        mounted.current = true;
        return () => { mounted.current = false; };
    }, [] );
    useEffect( () => {
        if ( status !== 'saved' ) return;
        const timer = setTimeout( () => setStatus( '' ), 2500 );
        return () => clearTimeout( timer );
    }, [ status ] );

    async function save( event ) {
        const pending = event.currentTarget.closest( '.inner-settings' )?.querySelector( 'input[data-pending-target]:not(:disabled)' );
        if ( pending ) {
            const section = pending.closest( 'details' );
            if ( section ) section.open = true;
            pending.setCustomValidity( __( 'Add your entry or clear the search field before saving.', 'simply-static' ) );
            pending.focus();
            pending.reportValidity();
            return;
        }
        setStatus( 'saving' );
        try {
            const result = await saveSettings();
            if ( mounted.current ) {
                setStatus( 'saved' );
                onSaved?.( result );
            }
        } catch ( error ) {
            if ( mounted.current ) {
                setErrorMessage( error?.message || __( 'Could not save settings. Please try again.', 'simply-static' ) );
                setStatus( 'error' );
            }
        }
    }

    return <>
        <span className={ 'ss-save-feedback ' + status } role="status">
            { status === 'saved' && __( 'Settings saved successfully.', 'simply-static' ) }
            { status === 'error' && errorMessage }
        </span>
        <Button variant="primary" disabled={ disabled || status === 'saving' } onClick={ save }>
            { status === 'saving' ? __( 'Saving…', 'simply-static' ) : __( 'Save Settings', 'simply-static' ) }
        </Button>
    </>;
}
