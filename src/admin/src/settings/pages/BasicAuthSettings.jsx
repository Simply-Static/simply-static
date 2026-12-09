import { Notice, TextControl, ToggleControl } from '@wordpress/components';
import { useContext } from '@wordpress/element';
import { SettingsContext } from '../context/SettingsContext';
import SaveSettingsButton from '../components/SaveSettingsButton';
import ProductTags from '../components/ProductTags';

const { __ } = wp.i18n;

export default function BasicAuthSettings() {
    const { settings, updateSetting, isPro } = useContext( SettingsContext );
    const canProtect = options.plan === 'pro' && isPro();
    const enabled = !!settings.http_basic_auth_on;
    const missingCredentials = !settings.http_basic_auth_username || !settings.http_basic_auth_password;

    return <div className="inner-settings">
        <section className="ss-panel" aria-labelledby="ss-auth-heading">
            <h2 className="ss-panel-heading" id="ss-auth-heading">{ __( 'WordPress access', 'simply-static' ) }</h2>
            <div className="ss-panel-body ss-auth-body">
                <p>{ __( 'If your host already protects WordPress with HTTP Basic Auth, enter those credentials here so Simply Static can fetch your pages during a push.', 'simply-static' ) }</p>
                <div className="ss-auth-credentials">
                    <TextControl label={ __( 'Basic Auth Username', 'simply-static' ) } autoComplete="off"
                        __next40pxDefaultSize __nextHasNoMarginBottom value={ settings.http_basic_auth_username ?? '' }
                        onChange={ value => updateSetting( 'http_basic_auth_username', value ) } />
                    <TextControl label={ __( 'Basic Auth Password', 'simply-static' ) } type="password" autoComplete="new-password"
                        __next40pxDefaultSize __nextHasNoMarginBottom value={ settings.http_basic_auth_password ?? '' }
                        onChange={ value => updateSetting( 'http_basic_auth_password', value ) } />
                </div>
                <div className="ss-auth-protection">
                    <div className="ss-tagged-control">
                        <ToggleControl label={ __( 'Enable Basic Auth', 'simply-static' ) }
                            help={ canProtect && __( 'Require these credentials when someone opens your WordPress site. After saving, open the WordPress homepage in a private window to check the prompt.', 'simply-static' ) }
                            aria-describedby={ canProtect ? undefined : 'ss-auth-protection-help' }
                            __nextHasNoMarginBottom disabled={ !canProtect } checked={ enabled }
                            onChange={ value => updateSetting( 'http_basic_auth_on', value ) } />
                        { !canProtect && <ProductTags products="pro" placement="enable-basic-auth" /> }
                    </div>
                    { !canProtect && <p id="ss-auth-protection-help" className="ss-field-note">
                        { __( 'Pro can turn on password protection for you. To set it up yourself, enable Basic Auth at your host and enter the credentials above.', 'simply-static' ) }
                    </p> }
                    { enabled && missingCredentials && <Notice status="warning" isDismissible={ false }>
                        { __( 'Enter both a username and a password to enable protection.', 'simply-static' ) }
                    </Notice> }
                </div>
            </div>
        </section>
        <div className="save-settings"><SaveSettingsButton /></div>
    </div>;
}
