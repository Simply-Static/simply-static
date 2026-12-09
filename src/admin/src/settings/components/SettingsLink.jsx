import { createContext, useContext } from '@wordpress/element';

export const SettingsScreenContext = createContext( 'dashboard' );

// Use stable screen and placement IDs so translations and search queries do not change attribution.
export default function SettingsLink( { href, campaign = 'resources', placement, children, ...props } ) {
    const screen = useContext( SettingsScreenContext );
    const url = new URL( href );
    url.searchParams.set( 'utm_source', 'plugin' );
    url.searchParams.set( 'utm_medium', 'settings' );
    url.searchParams.set( 'utm_campaign', campaign );
    url.searchParams.set( 'utm_content', `${ screen }-${ placement }` );

    return <a href={ url.href } target="_blank" rel="noopener noreferrer" { ...props }>{ children }</a>;
}
