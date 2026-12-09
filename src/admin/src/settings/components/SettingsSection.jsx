import ProductTags from './ProductTags';
import StudioIcon from './StudioIcon';

export default function SettingsSection( { title, hint, requires, placement = 'section', initiallyOpen = false, children } ) {
    return <details className="ss-panel ss-settings-section" open={ initiallyOpen }>
        <summary>
            <strong data-ss-section-title>{ title }</strong>
            { hint && <span className="ss-row-description">{ hint }</span> }
            { requires && <ProductTags products={ requires } placement={ placement } /> }
            <StudioIcon name="down" />
        </summary>
        <div className="ss-panel-body">
            { children }
        </div>
    </details>;
}
