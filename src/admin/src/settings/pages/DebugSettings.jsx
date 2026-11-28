import SaveSettingsButton from "../components/SaveSettingsButton";
import LogButtons from "../components/LogButtons";
import SettingsSection from "../components/SettingsSection";
import { Button, Notice, TextControl, ToggleControl, TextareaControl } from "@wordpress/components";
import {useContext, useState} from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import {SettingsContext} from "../context/SettingsContext";
import StudioNotice from "../components/StudioNotice";

const {__} = wp.i18n;

function DebugSettings() {
    const {
        settings,
        updateSetting,
        isStudio
    } = useContext(SettingsContext);
    const [clearingTemp, setClearingTemp] = useState(false);
    const [clearNotice, setClearNotice] = useState(null);

    const handleClearTemp = async () => {
        setClearingTemp(true);
        setClearNotice(null);
        try {
            const resp = await apiFetch({path: '/simplystatic/v1/clear-temp-files', method: 'POST'});
            let data = resp;
            // Some endpoints in this app return JSON string, some parsed.
            if (typeof resp === 'string') {
                try {
                    data = JSON.parse(resp);
                } catch (e) { /* ignore */
                }
            }
            if (data && data.status === 200) {
                setClearNotice({type: 'success', message: __('Temporary files cleared.', 'simply-static')});
            } else {
                const msg = (data && data.message) ? data.message : __('Could not clear temporary files.', 'simply-static');
                setClearNotice({type: 'error', message: msg});
            }
        } catch (e) {
            setClearNotice({type: 'error', message: __('Request failed. Please try again.', 'simply-static')});
        } finally {
            setClearingTemp(false);
        }
    };

    return (<div className="inner-settings ss-panel-list">
        <SettingsSection title={ __('Debug Log', 'simply-static') } hint={__('Record what happens during a push.', 'simply-static')} initiallyOpen>
                <ToggleControl
                    label={__('Activate Debug Log', 'simply-static')}
                    help={__('Log each step of a push. You can download the resulting file from the dashboard header.', 'simply-static')}
                    __nextHasNoMarginBottom
                    checked={!!settings.debugging_mode}
                    onChange={(value) => {
                        updateSetting('debugging_mode', value);
                    }}
                />
                { options.log_file && options.can_manage_settings && <LogButtons /> }
            </SettingsSection>

        <SettingsSection title={ __('Temporary Files', 'simply-static') } hint={__('Choose where to build and store temporary files.', 'simply-static')}>
                {isStudio() &&
                    <StudioNotice
                        heading={__('Temporary files are managed by Studio', 'simply-static')}
                    >
                        <p>{__('Studio provisions and cleans up build storage automatically for each environment, so there is no temporary directory to configure.', 'simply-static')}</p>
                    </StudioNotice>
                }
                <TextControl
                    label={__('Temporary Files Directory', 'simply-static')}
                    type={"text"}
                    placeholder={options.temp_files_dir}
                    help={__('Optionally specify the directory to save your temporary files. This directory must exist and be writable.', 'simply-static')}
                    __next40pxDefaultSize
                    __nextHasNoMarginBottom
                    disabled={isStudio()}
                    value={settings.temp_files_dir}
                    onChange={(temp_dir) => {
                        updateSetting('temp_files_dir', temp_dir);
                    }}
                />

                {clearNotice && (
                    <>
                        <Notice status={clearNotice.type} isDismissible={true}
                                onRemove={() => setClearNotice(null)}>
                            {clearNotice.message}
                        </Notice>

                    </>
                )}

                <Button
                    isSecondary
                    onClick={handleClearTemp}
                    disabled={isStudio() || clearingTemp}
                    isBusy={clearingTemp}
                >
                    {clearingTemp ? __('Clearing…', 'simply-static') : __('Clear Temporary Files', 'simply-static')}
                </Button>
            </SettingsSection>

        <SettingsSection title={ __('Whitelist Plugins', 'simply-static') } hint={__('Skip known plugins when running diagnostics.', 'simply-static')}>
                <TextareaControl
                    label={__('Whitelist plugins in diagnostics', 'simply-static')}
                    placeholder={"autoptimize\nwp-search-with-algolia\nwp-rocket"}
                    help={__('Enter one plugin slug per line to skip it in the compatibility check.', 'simply-static')}
                    __nextHasNoMarginBottom
                    value={settings.whitelist_plugins}
                    onChange={(value) => {
                        updateSetting('whitelist_plugins', value);
                    }}
                />
            </SettingsSection>

        <SettingsSection title={ __('Proxy Setup', 'simply-static') } hint={__('Set the public address used by your reverse proxy.', 'simply-static')}>
                {isStudio() &&
                    <StudioNotice
                        heading={__('Proxy setup is handled by Studio', 'simply-static')}
                    >
                        <p>{__('Studio already knows the WordPress origin and public Studio URL for this environment, so you do not need to configure a proxy URL manually.', 'simply-static')}</p>
                    </StudioNotice>
                }
                <TextControl
                    label={__('Origin URL', 'simply-static')}
                    type={"url"}
                    help={__('If visitors reach WordPress through a reverse proxy, enter its public URL.', 'simply-static')}
                    placeholder={options.home}
                    autoComplete={"off"}
                    __next40pxDefaultSize
                    __nextHasNoMarginBottom
                    disabled={isStudio()}
                    value={settings.origin_url}
                    onChange={(origin_url) => {
                        updateSetting('origin_url', origin_url);
                    }}
                />
            </SettingsSection>

        <SettingsSection title={ __('Cron', 'simply-static') } hint={__('Run background tasks with a server scheduler.', 'simply-static')}>
                {isStudio() &&
                    <StudioNotice
                        heading={__('Cron is automatic on Studio', 'simply-static')}
                    >
                        <p>{__('Studio starts builds automatically when your site changes, so you do not need a server-side cron job to trigger exports.', 'simply-static')}</p>
                    </StudioNotice>
                }
                <ToggleControl
                    label={__('Use server-side cron job', 'simply-static')}
                    help={__('Enable this if you use a server-side cron job instead of the default WP-Cron.', 'simply-static')}
                    __nextHasNoMarginBottom
                    disabled={isStudio()}
                    checked={!!settings.server_cron}
                    onChange={(value) => {
                        updateSetting('server_cron', value);
                    }}
                />
            </SettingsSection>

        <div className={"save-settings"}>
            <SaveSettingsButton />
        </div>
    </div>)
}

export default DebugSettings;
