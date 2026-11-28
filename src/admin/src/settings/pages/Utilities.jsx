import SettingsSection from "../components/SettingsSection";
import {Button, Notice, Animate, ClipboardButton} from "@wordpress/components";
import {useState, useContext} from "@wordpress/element";
import {SettingsContext} from "../context/SettingsContext";
import StudioIcon from "../components/StudioIcon";
import OperationsMode from "../components/OperationsMode";

const {__} = wp.i18n;

function UtilityGroup({ icon, title, children }) {
    return <section className="ss-utility-group">
        <h2 className="ss-utility-heading"><StudioIcon name={icon} />{title}</h2>
        {children}
    </section>;
}

function Utilities() {

    const {
        importSettings,
        resetSettings,
        migrateSettings,
        resetDatabase,
        resetBackgroundQueue,
        isRunning,
        isPaused,
        isRollbackRunning,
    } = useContext(SettingsContext);
    const [isExport, setIsExport] = useState(false);
    const [isImport, setIsImport] = useState(false);
    const [isReset, setIsReset] = useState(false);
    const [isResetDatabase, setIsResetDatabase] = useState(false);
    const [isMigrate, setIsMigrate] = useState(false);
    const [hasCopied, setHasCopied] = useState(false);
    const [importData, setImportData] = useState('');
    const [exportJson, setExportJson] = useState('');
    const [exportLoading, setExportLoading] = useState(false);
    const [exportError, setExportError] = useState('');
    const [isResetBackgroundQueue, setIsResetBackgroundQueue] = useState(false);
    const [pendingAction, setPendingAction] = useState('');
    const [actionError, setActionError] = useState('');
    const maintenanceLocked = isRunning || isPaused || isRollbackRunning;
    const isBusy = pendingAction !== '';
	const hasOperationsMode = 'undefined' !== typeof options && 'pro' === options.plan && !!options.operations_mode;

    const setImportDataValue = event => {
        setImportData(event.target.value);
        setActionError('');
    };

    const finishSuccessNotice = (setter) => {
        setter(true);
        window.setTimeout(() => setter(false), 2000);
    }

    const runAction = async (name, action, successSetter) => {
        setPendingAction(name);
        setActionError('');
        try {
            await action();
            finishSuccessNotice(successSetter);
            return true;
        } catch (error) {
            setActionError(
                error && error.message
                    ? error.message
                    : __('The requested action could not be completed.', 'simply-static')
            );
            return false;
        } finally {
            setPendingAction('');
        }
    };

    const runImportSettings = async () => {
        let parsed;
        try {
            parsed = JSON.parse(importData);
            if (!parsed || Array.isArray(parsed) || typeof parsed !== 'object') {
                throw new Error(__('Import data must be a JSON object.', 'simply-static'));
            }
        } catch (error) {
            setActionError(
                error && error.message
                    ? error.message
                    : __('Enter valid settings JSON before importing.', 'simply-static')
            );
            return;
        }

        await runAction('import', () => importSettings(parsed), setIsImport);
    }

    const runResetSettings = () => runAction('reset-settings', resetSettings, setIsReset);

    const runResetDatabase = () => runAction('reset-database', resetDatabase, setIsResetDatabase);

    const runMigrateSettings = async () => {
        const succeeded = await runAction('migrate', migrateSettings, setIsMigrate);
        if (succeeded) {
            window.setTimeout(() => window.location.reload(), 1000);
        }
    }

    const runResetBackgroundQueue = () => runAction(
        'reset-background',
        resetBackgroundQueue,
        setIsResetBackgroundQueue
    );

    const startExport = () => {
        setIsExport(true);
        setExportLoading(true);
        setExportError('');
        // Fetch sanitized settings intended for export (excludes site-specific keys)
        wp.apiFetch({ path: '/simplystatic/v1/settings/export', method: 'GET' })
            .then((resp) => {
                try {
                    // Endpoint returns JSON-encoded string (php json_encode). If resp is string, try parse; else use as object
                    let obj = resp;
                    if (typeof resp === 'string') {
                        obj = JSON.parse(resp);
                    }
                    const pretty = JSON.stringify(obj || {}, null, 2);
                    setExportJson(pretty);
                } catch (e) {
                    setExportError(__('Failed to prepare export JSON.', 'simply-static'));
                    setExportJson('');
                }
            })
            .catch(() => {
                setExportError(__('Failed to fetch export data.', 'simply-static'));
                setExportJson('');
            })
            .finally(() => setExportLoading(false));
    };

    return (
        <div className="inner-settings ss-utilities">
            {maintenanceLocked && (
                <Notice status="warning" isDismissible={false}>
                    <p>{__('Import, reset, and migration actions are unavailable until the active export or rollback finishes.', 'simply-static')}</p>
                </Notice>
            )}
            {actionError && (
                <Notice status="error" isDismissible onRemove={() => setActionError('')}>
                    <p>{actionError}</p>
                </Notice>
            )}
            <UtilityGroup icon="copy" title={__('Configuration', 'simply-static')}>
                <SettingsSection title={__('Export settings', 'simply-static')} hint={__('Back up your settings as JSON.', 'simply-static')}>
                    {!isExport || exportError ? <>
                        {exportError && <Notice status="error" isDismissible={false}>{exportError}</Notice>}
                        <Button variant="secondary" onClick={startExport}>{__('Export Settings', 'simply-static')}</Button>
                    </> : exportLoading ? <p role="status">{__('Preparing export...', 'simply-static')}</p> : <>
                        <textarea className="ss-utility-json" aria-label={__('Exported settings', 'simply-static')} rows={7} value={exportJson} readOnly />
                        <div className="ss-utility-actions">
                            <Button variant="primary" download="simply-static-settings.json"
                                href={'data:application/json;charset=utf-8,' + encodeURIComponent(exportJson)}>
                                <StudioIcon name="download" />{__('Download JSON', 'simply-static')}
                            </Button>
                            <ClipboardButton variant="secondary" text={exportJson} onCopy={() => setHasCopied(true)} onFinishCopy={() => setHasCopied(false)}>
                                {hasCopied ? __('Copied!', 'simply-static') : __('Copy export data', 'simply-static')}
                            </ClipboardButton>
                        </div>
                    </>}
                </SettingsSection>
                <SettingsSection title={__('Import settings', 'simply-static')} hint={__('Restore settings from a JSON backup.', 'simply-static')}>
                    <p>{__('Paste the JSON from a Simply Static settings export.', 'simply-static')}</p>
                    <label className="screen-reader-text" htmlFor="ss-import-data">
                        {__('Settings JSON to import', 'simply-static')}
                    </label>
                    <textarea
                        id="ss-import-data" className="ss-utility-json"
                        rows="8"
                        name="import-data"
                        value={importData}
                        onChange={setImportDataValue}
                    />
                    <p>
                        <Button onClick={runImportSettings}
                                disabled={maintenanceLocked || isBusy || importData.trim() === ''}
                                isBusy={pendingAction === 'import'}
                                variant="primary">{__('Import Settings', 'simply-static')}</Button>
                    </p>
                    {isImport ?
                        <Animate type="slide-in" options={{origin: 'top'}}>
                            {() => (
                                <Notice status="success" isDismissible={false}>
                                    <p>
                                        {__('Settings imported successfully.', 'simply-static')}
                                    </p>
                                </Notice>
                            )}
                        </Animate>
                        :
                        ''
                    }
                </SettingsSection>

            </UtilityGroup>
            {hasOperationsMode && <UtilityGroup icon="lock" title={__('Settings access', 'simply-static')}><OperationsMode /></UtilityGroup>}
            <UtilityGroup icon="refresh" title={__('Maintenance', 'simply-static')}>
                <SettingsSection title={__('Reset', 'simply-static')} hint={__('Restore defaults or clear a stuck export queue.', 'simply-static')}>
                    <div className="ss-utility-resets">
                        <div>
                            <p>{__('Restore all plugin settings to their defaults. Export a backup first to keep your configuration.', 'simply-static')}</p>
                            <Button onClick={runResetSettings} disabled={maintenanceLocked || isBusy} isBusy={pendingAction === 'reset-settings'} variant="secondary" isDestructive>
                                {__('Reset Plugin Settings', 'simply-static')}
                            </Button>
                        </div>
                        <div>
                            <p>{__('Recreate the export table and keep your current settings.', 'simply-static')}</p>
                            <Button onClick={runResetDatabase} disabled={maintenanceLocked || isBusy} isBusy={pendingAction === 'reset-database'} variant="secondary" isDestructive>
                                {__('Reset Database Table', 'simply-static')}
                            </Button>
                        </div>
                        <div>
                            <p>{__('Clear the background queue and its locks if a push is stuck.', 'simply-static')}</p>
                            <Button onClick={runResetBackgroundQueue} disabled={isBusy} isBusy={pendingAction === 'reset-background'} variant="secondary">
                                {__('Reset Background Queue', 'simply-static')}
                            </Button>
                        </div>
                    </div>
                    {isReset ?
                        <Animate type="slide-in" options={{origin: 'top'}}>
                            {() => (
                                <Notice status="success" isDismissible={false}>
                                    <p>
                                        {__('Settings reset successfully.', 'simply-static')}
                                    </p>
                                </Notice>
                            )}
                        </Animate>
                        :
                        ''
                    }
                    {isResetDatabase ?
                        <Animate type="slide-in" options={{origin: 'top'}}>
                            {() => (
                                <Notice status="success" isDismissible={false}>
                                    <p>
                                        {__('Database table reset successfully.', 'simply-static')}
                                    </p>
                                </Notice>
                            )}
                        </Animate>
                        :
                        ''
                    }
                    {isResetBackgroundQueue ?
                        <Animate type="slide-in" options={{origin: 'top'}}>
                            {() => (
                                <Notice status="success" isDismissible={false}>
                                    <p>
                                        {__('Background queue reset successfully.', 'simply-static')}
                                    </p>
                                </Notice>
                            )}
                        </Animate>
                        :
                        ''
                    }
                </SettingsSection>

                <SettingsSection title={__('Migrate Settings', 'simply-static')} hint={__('Bring settings forward from an older plugin version.', 'simply-static')}>
                    <p>{__('Migrate all of your settings to Simply Static 3.0', 'simply-static')}</p>
                    <p>
                        <Button onClick={runMigrateSettings}
                                disabled={maintenanceLocked || isBusy}
                                isBusy={pendingAction === 'migrate'}
                                variant="primary">{__('Migrate settings', 'simply-static')}</Button>
                    </p>
                    {isMigrate ?
                        <Animate type="slide-in" options={{origin: 'top'}}>
                            {() => (
                                <Notice status="success" isDismissible={false}>
                                    <p>
                                        {__('Settings migration completed successfully.', 'simply-static')}
                                    </p>
                                </Notice>
                            )}
                        </Animate>
                        :
                        ''
                    }
                </SettingsSection>
            </UtilityGroup>
        </div>
    )
}

export default Utilities;
