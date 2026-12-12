import { useContext } from '@wordpress/element';
import { SettingsContext } from '../context/SettingsContext';
import { PRO_URL, STUDIO_URL } from '../utils/productLinks';
import SettingsLink from './SettingsLink';

const { __ } = wp.i18n;

export default function ProductTags( { products, placement } ) {
    const { isStudio } = useContext( SettingsContext );
    if ( !products || isStudio?.() ) return null;

    return <span className="ss-product-tags">
        { products !== 'studio' && <SettingsLink href={ PRO_URL } campaign="pro" placement={ placement }
            aria-label={ __( 'Included with Simply Static Pro', 'simply-static' ) }>{ __( 'Pro', 'simply-static' ) }</SettingsLink> }
        { products === 'both' && ( placement === 'borlabs-cookie'
            ? <span>{ __( 'or', 'simply-static' ) }</span>
            : <span aria-hidden="true">+</span> ) }
        { products !== 'pro' && <SettingsLink href={ STUDIO_URL } campaign="studio" placement={ placement }
            aria-label={ __( 'Included with Simply Static Studio', 'simply-static' ) }>{ __( 'Studio', 'simply-static' ) }</SettingsLink> }
    </span>;
}
