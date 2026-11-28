import { useContext } from '@wordpress/element';
import { SettingsContext } from '../context/SettingsContext';
import { PRO_URL, STUDIO_URL } from '../utils/productLinks';

const { __ } = wp.i18n;

export default function ProductTags( { products } ) {
    const { isStudio } = useContext( SettingsContext );
    if ( !products || isStudio?.() ) return null;

    return <span className="ss-product-tags">
        { products !== 'studio' && <a href={ PRO_URL } target="_blank" rel="noopener noreferrer"
            aria-label={ __( 'Included with Simply Static Pro', 'simply-static' ) }>{ __( 'Pro', 'simply-static' ) }</a> }
        { products === 'both' && <span aria-hidden="true">+</span> }
        { products !== 'pro' && <a href={ STUDIO_URL } target="_blank" rel="noopener noreferrer"
            aria-label={ __( 'Included with Simply Static Studio', 'simply-static' ) }>{ __( 'Studio', 'simply-static' ) }</a> }
    </span>;
}
