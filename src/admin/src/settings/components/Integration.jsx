import ProductTags from './ProductTags';
import StudioIcon from './StudioIcon';
import { Popover, ToggleControl } from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';

const { __, sprintf } = wp.i18n;

const brandedIntegrations = new Set( [
    'aio-seo', 'beaver-builder', 'borlabs-cookie', 'bricks-builder', 'burst-statistics', 'complianz', 'cookieyes', 'divi', 'elementor',
    'github', 'independent-analytics', 'jet-smart-filters', 'koko-analytics', 'nsg-seo-generator', 'oxygen-builder',
    'rank-math', 'search-and-filter', 'seopress', 'shortpixel', 'termageddon-usercentrics', 'the-events-calendar', 'yoast',
    'contact-form-7', 'fluentform', 'forminator', 'gravityforms', 'kadence-forms', 'ninja-forms', 'sureforms', 'wpforms', 'ws-form',
] );

const featureIcons = new Map( [
    [ 'ss-adminbar', 'menu' ], [ 'ss-command-center', 'activity' ], [ 'ss-uam', 'lock' ],
    [ 'environments', 'environment' ], [ 'multisite', 'copy' ], [ 'multilingual', 'language' ],
    [ 'markdown', 'edit' ], [ 'redirection', 'link' ], [ 'static-snapshot', 'copy' ],
] );

const logoAliases = new Map( [
    [ 'search-filter-pro', 'search-and-filter' ], [ 'bricks', 'bricks-builder' ], [ 'bricks-forms', 'bricks-builder' ],
    [ 'elementor-forms', 'elementor' ], [ 'oxygen-forms', 'oxygen-builder' ],
] );

// Match the add-on's registered IDs only. The Marketplace byline identifies the
// publisher, which isn't necessarily Woo even for a "WooCommerce ..." title.
const marketplace = __( 'Woo Marketplace', 'simply-static' );
const woo = { publisher: 'Woo', store: marketplace };
const wombat = { publisher: 'Studio Wombat', logo: 'studio-wombat' };
const wooSources = new Map( [
    [ 'sswc-advanced-product-fields', { publisher: 'Studio Wombat' } ],
    [ 'sswc-woocommerce-product-tables', wombat ],
    [ 'sswc-product-search-woocommerce-pro', wombat ],
    [ 'sswc-woocommerce-discount-pricing', wombat ],
    [ 'sswc-woocommerce-quantity-manager-pro', wombat ],
    [ 'sswc-product-addons', woo ],
    [ 'sswc-subscriptions', woo ],
    [ 'sswc-product-bundles', woo ],
    [ 'sswc-bookings', woo ],
    [ 'sswc-conditional-shipping-payments', woo ],
    [ 'sswc-table-rate-shipping', woo ],
    [ 'sswc-woopayments', woo ],
    [ 'sswc-smart-coupons', { publisher: 'StoreApps', store: marketplace } ],
    [ 'sswc-stripe', { publisher: 'Stripe', store: marketplace } ],
    [ 'sswc-measurement-price', { publisher: 'SkyVerge', store: marketplace } ],
    [ 'sswc-product-feeds', { publisher: 'Ademti Software', store: marketplace } ],
    [ 'sswc-extra-product-options', { publisher: 'ThemeComplete', store: 'CodeCanyon' } ],
    [ 'sswc-multi-currency', { publisher: 'VillaTheme', store: 'CodeCanyon' } ],
    [ 'sswc-request-a-quote', { publisher: 'YITH' } ],
    [ 'sswc-dynamic-pricing', { publisher: 'YITH' } ],
] );

function IntegrationSource( { publisher, store } ) {
    return <span className="ss-integration-source">
        { store
            /* translators: 1: extension publisher, 2: marketplace name. */
            ? sprintf( __( 'By %1$s · %2$s', 'simply-static' ), publisher, store )
            /* translators: %s: extension publisher. */
            : sprintf( __( 'By %s', 'simply-static' ), publisher ) }
    </span>;
}

function IntegrationMark( { id, source } ) {
    const [ failed, setFailed ] = useState( false );
    const brand = source?.logo || logoAliases.get( id ) || id;
    const showLogo = options.integration_logos_url && ( source || brandedIntegrations.has( brand ) ) && !failed;
    return <span className="ss-integration-mark" aria-hidden="true">
        { showLogo
            ? <img src={ options.integration_logos_url + '/' + brand + '.png' } alt=""
                width="32" height="32" loading="lazy" onError={ () => setFailed( true ) } />
            : <StudioIcon name={ featureIcons.get( id ) || 'settings' } /> }
    </span>;
}

function HeadlessBadge( { id } ) {
    const [ anchor, setAnchor ] = useState( null );
    const tooltipId = 'ss-headless-help-' + id;
    const show = event => setAnchor( event.currentTarget );
    const hide = () => setAnchor( null );

    useEffect( () => {
        if ( !anchor ) return;
        const dismiss = event => { if ( event.key === 'Escape' ) setAnchor( null ); };
        const ownerDocument = anchor.ownerDocument;
        ownerDocument.addEventListener( 'keydown', dismiss );
        return () => ownerDocument.removeEventListener( 'keydown', dismiss );
    }, [ anchor ] );

    return <span onPointerLeave={ event => {
        if ( event.pointerType !== 'touch' && anchor !== anchor?.ownerDocument.activeElement ) hide();
    } }>
        <button type="button" className="ss-integration-mode" aria-describedby={ anchor ? tooltipId : undefined }
            onPointerEnter={ event => { if ( event.pointerType !== 'touch' ) show( event ); } }
            onFocus={ show } onBlur={ hide } onClick={ show }>
            { __( 'Headless', 'simply-static' ) } <StudioIcon name="help" />
        </button>
        { anchor && <Popover anchor={ anchor } placement="top" offset={ 0 } shift resize={ false }
            focusOnMount={ false } animate={ false } variant="unstyled" onClose={ hide }>
            <div id={ tooltipId } role="tooltip" className="ss-headless-tooltip">
                { id === 'borlabs-cookie'
                    ? __( 'Studio queues consent logs and statistics for up to seven days and imports them when WordPress runs again. Other hosts need a reachable WordPress REST API.', 'simply-static' )
                    : __( 'WordPress must stay online and reachable for this integration to work on your static site.', 'simply-static' ) }
            </div>
        </Popover> }
    </span>;
}

function IntegrationAction( { integration, settings, toggleIntegration } ) {
    const { id, name, pro, can_run: canRun } = integration;
    const canUse = options.plan === 'pro' || !pro;
    if ( integration.category === 'forms' ) {
        let status = __( 'Not detected', 'simply-static' );
        if ( canRun ) {
            status = __( 'Detected', 'simply-static' );
            if ( canUse ) status = settings.use_forms ? __( 'Forms enabled', 'simply-static' ) : __( 'Forms disabled', 'simply-static' );
        }
        return <>
            <small>{ status }</small>
            { !canUse && <ProductTags products={ integration.products || 'both' } placement={ id } /> }
        </>;
    }

    const selected = settings.integrations;
    const isActive = Array.isArray( selected ) ? selected.includes( id ) : integration.active;
    const requiresStudio = id === 'static-snapshot' && !canRun;
    const disabledByCommandCenter = id === 'ss-adminbar' && Array.isArray( selected ) && selected.includes( 'ss-command-center' );
    return <>
        { requiresStudio && <ProductTags products="studio" placement={ id } /> }
        { !canRun && !requiresStudio && <small>{ integration.always_active ? __( 'Not detected', 'simply-static' ) : __( 'Missing plugin', 'simply-static' ) }</small> }
        { !canUse && !requiresStudio && <ProductTags products={ integration.products || 'both' } placement={ id } /> }
        { canRun && canUse && integration.always_active && <small>{ integration.active ? __( 'Active automatically', 'simply-static' ) : __( 'Inactive', 'simply-static' ) }</small> }
        { canRun && canUse && !integration.always_active && <ToggleControl
            aria-label={ name || id }
            __nextHasNoMarginBottom
            checked={ !disabledByCommandCenter && isActive }
            disabled={ disabledByCommandCenter }
            onChange={ value => toggleIntegration( id, value ) }
        /> }
        { disabledByCommandCenter && <small>{ __( 'Disabled by Command Center', 'simply-static' ) }</small> }
    </>;
}

export default function Integration( { integration, settings, toggleIntegration } ) {
    const { id, name, description } = integration;
    const source = options.woocommerce_addon_active && integration.category === 'woocommerce' ? wooSources.get( id ) : null;
    const headlessOnly = integration.category !== 'forms' && ( integration.site_mode || integration.category ) === 'headless';
    return <article className="ss-integration">
        <IntegrationMark id={ id } source={ source } />
        <div className="ss-integration-description">
            <div className="ss-integration-title">
                <h3>{ name || id }</h3>
                { source && <IntegrationSource { ...source } /> }
                { headlessOnly && <HeadlessBadge id={ id } /> }
            </div>
            { description && <p>{ description }</p> }
        </div>
        <div className="ss-integration-action">
            <IntegrationAction integration={ integration } settings={ settings } toggleIntegration={ toggleIntegration } />
        </div>
    </article>;
}
