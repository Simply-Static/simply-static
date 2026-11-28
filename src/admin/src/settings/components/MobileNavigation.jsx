import { Modal } from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';
import StudioIcon from './StudioIcon';
import { hrefFor } from '../utils/navigation';

const { __ } = wp.i18n;

export default function MobileNavigation( { groups, current } ) {
    const [ open, setOpen ] = useState( false );
    useEffect( () => {
        if ( !open ) return;
        const desktop = window.matchMedia( '(min-width: 783px)' );
        const close = () => setOpen( false );
        desktop.addEventListener( 'change', close );
        window.addEventListener( 'hashchange', close );
        return () => {
            desktop.removeEventListener( 'change', close );
            window.removeEventListener( 'hashchange', close );
        };
    }, [ open ] );

    const title = __( 'Dashboard navigation', 'simply-static' );
    function link( page, label = page.title ) {
        return <a key={ page.path } href={ hrefFor( page.path ) } aria-current={ page === current ? 'page' : undefined }
            onClick={ event => { if ( !event.metaKey && !event.ctrlKey && !event.shiftKey && !event.altKey ) setOpen( false ); } }>
            { label }
        </a>;
    }
    return <>
        <button type="button" className="ss-menu-trigger" aria-label={ title } aria-haspopup="dialog" aria-expanded={ open } onClick={ () => setOpen( true ) }>
            <StudioIcon name="menu" /><span>{ __( 'Menu', 'simply-static' ) }</span>
        </button>
        { open && <Modal title={ title } className="ss-navigation-sheet" onRequestClose={ () => setOpen( false ) }>
            <nav aria-label={ __( 'Simply Static sections', 'simply-static' ) }>
                { groups.map( group => group.pages.length === 1
                    ? link( group.pages[ 0 ], group.label === group.pages[ 0 ].title || group.pages[ 0 ].path === '/' ? group.label : group.pages[ 0 ].title )
                    : <details key={ group.label } open={ group.pages.includes( current ) }>
                        <summary>{ group.label }<StudioIcon name="down" /></summary>
                        <div>{ group.pages.map( page => link( page ) ) }</div>
                    </details> ) }
            </nav>
        </Modal> }
    </>;
}
