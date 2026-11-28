import {useState, createContext, useEffect, useRef} from "@wordpress/element";
import { getDiagnosticGroups } from '../utils/diagnostics';
import apiFetch from '@wordpress/api-fetch';
import useInterval from "../../hooks/useInterval";

const {__} = wp.i18n;

export const SettingsContext = createContext();

export const parseActionResponse = ( response ) => {
    let parsed = response;
    if ( typeof response === 'string' ) {
        try {
            parsed = JSON.parse( response );
        } catch ( error ) {
            throw new Error( __( 'The server returned an invalid response.', 'simply-static' ) );
        }
    }

    if ( parsed && typeof parsed === 'object' ) {
        const status = Number.parseInt( parsed.status, 10 );
        if ( Number.isFinite( status ) && status >= 400 ) {
            throw new Error(
                parsed.message || __( 'The requested action could not be completed.', 'simply-static' )
            );
        }
    }

    return parsed;
};

function SettingsContextProvider(props) {
    const normalizeSnapshotRollback = (rollback = {}) => {
        return {
            running: !!rollback.running,
            status: rollback.status || {},
            progress: rollback.progress || {},
            message: rollback.message || __('Rollback in progress. Simply Static export actions are locked until the rollback has finished.', 'simply-static'),
        };
    };

    const [builds, setBuilds] = useState(options.builds || {});
    const pendingPush = useRef(null);
    const [isStarting, setIsStarting] = useState(false);
    const [isRunning, setIsRunning] = useState(false);
    const [isDelayed, setIsDelayed] = useState(0);
    const [isPaused, setIsPaused] = useState(false);
    const [isResumed, setIsResumed] = useState(false);
    const [snapshotRollback, setSnapshotRollback] = useState(() => normalizeSnapshotRollback(options.snapshot_rollback));
    const [settings, setSettings] = useState({});
    const settingsRef = useRef(settings);
    const [configs, setConfigs] = useState({});
    const [passedChecks, setPassedChecks] = useState(null);
    const [statusAvailability, setStatusAvailability] = useState('checking');
    const [lastExportEnd, setLastExportEnd] = useState(options.last_export_end || '');
    const [lastPush, setLastPush] = useState({});
    const [blogId, setBlogId] = useState(options.blog_id || 1);
    const [queuedIntegrations, setQueuedIntegrations] = useState([]);
    const runningCheckPending = useRef(false);
    const isRollbackRunning = !!snapshotRollback.running;

    const getSettings = () => {
        return apiFetch({path: '/simplystatic/v1/settings'}).then((options) => {
            settingsRef.current = options;
            setSettings(options);
            return options;
        });
    }

    const saveSettings = () => {
        // If there are queued integrations that require a reload, capture before save.
        const shouldReload = queuedIntegrations && queuedIntegrations.length > 0;

        return apiFetch({
            path: '/simplystatic/v1/settings',
            method: 'POST',
            data: settingsRef.current,
        }).then(resp => {
            const result = parseActionResponse(resp);
            if ( Number( result?.status ) !== 200 ) {
                throw new Error( __( 'Could not save settings. Please try again.', 'simply-static' ) );
            }
            // Clear any queued integration markers and resolve with reload hint.
            setQueuedIntegrations([]);
            return { resp, shouldReload };
        });
    }

    const resetSettings = () => {
        return apiFetch({
            path: '/simplystatic/v1/settings/reset',
            method: 'POST'
        }).then(resp => {
            const response = parseActionResponse(resp);
            if (response.status === 200 && response.data) {
                settingsRef.current = response.data;
                setSettings(response.data);
            }
            return response;
        });
    }

    const resetDatabase = () => {
        return apiFetch({
            path: '/simplystatic/v1/settings/reset-database',
            method: 'POST',
        }).then(parseActionResponse);
    }

    const resetBackgroundQueue = () => {
        return apiFetch({
            path: '/simplystatic/v1/settings/reset-background-queue',
            method: 'POST',
        }).then(parseActionResponse);
    }

    const updateFromNetwork = (blogId) => {
        return apiFetch({
            path: '/simplystatic/v1/update-from-network',
            method: 'POST',
            data: {
                'blog_id': blogId,
            }
        }).then(parseActionResponse).then(getSettings);
    }

    const checkIfRunning = async () => {
        if (runningCheckPending.current) {
            return;
        }

        runningCheckPending.current = true;
        const attempt = pendingPush.current;
        const afterAcceptance = attempt?.accepted;
        try {
            const resp = await apiFetch({
                path: '/simplystatic/v1/is-running',
                method: 'GET'
            });
            const json = parseActionResponse(resp);
            // An idle poll launched before the click or before the start request settled
            // can still describe the previous push.
            if (attempt !== pendingPush.current) return;
            if (typeof json?.running !== 'boolean' || typeof json?.paused !== 'boolean') {
                throw new Error('Invalid push status');
            }
            if (attempt && (json.running || json.paused || afterAcceptance)) {
                pendingPush.current = null;
                setIsStarting(false);
            }
            setStatusAvailability('ready');
            setLastPush({ start: json.last_export_start, result: json.last_export_result, progress: json.progress });
            if ('last_export_end' in json) setLastExportEnd(json.last_export_end);
            setIsRunning(json.running);
            setIsPaused(json.paused);
            if ( json.snapshot_rollback ) {
                setSnapshotRollback(normalizeSnapshotRollback(json.snapshot_rollback));
            }
            if ( json.delayed ) {
              setIsDelayed(json.delayed_until);
            }
        } catch (error) {
            setStatusAvailability('unavailable');
        } finally {
            runningCheckPending.current = false;
        }
    }

    const startPush = async (data, performStart) => {
        if (pendingPush.current || isRunning || isPaused || isRollbackRunning) return;
        const attempt = { accepted: false };
        pendingPush.current = attempt;
        setIsStarting(true);
        setIsResumed(false);
        try {
            const response = performStart ? await performStart() : await apiFetch({ path: '/simplystatic/v1/start-export', method: 'POST', data });
            const result = typeof response === 'string' ? JSON.parse(response) : response;
            if (Number(result?.status) !== 200) {
                throw result || new Error(__('The export could not be started. Please try again.', 'simply-static'));
            }
            attempt.accepted = true;
        } catch (error) {
            if (pendingPush.current === attempt) {
                pendingPush.current = null;
                setIsStarting(false);
            }
            throw error;
        } finally {
            // A successful start has persisted the job. A fresh read can now
            // confirm either a running worker or a push that finished inline.
            checkIfRunning();
        }
    };

    const importSettings = (newSettings) => {
        return apiFetch({
            path: '/simplystatic/v1/settings',
            method: 'POST',
            data: {
                ...newSettings,
                __simply_static_import: true,
            },
        }).then(parseActionResponse).then(getSettings);
    }

    const migrateSettings = () => {
        return apiFetch({
            path: '/simplystatic/v1/migrate',
            method: 'POST',
            data: { migrate: true },
        }).then(parseActionResponse).then(getSettings);
    }

    const updateSetting = (key, value) => {
        // Use functional update to avoid race conditions when calling updateSetting multiple times in quick succession
        setSettings(prevSettings => {
            const nextSettings = {...prevSettings, [key]: value};
            settingsRef.current = nextSettings;

            return nextSettings;
        });
    };

    const getStatus = async () => {
        try {
            const results = await apiFetch({path: '/simplystatic/v1/system-status'});
            const checks = getDiagnosticGroups(results).flatMap(group => group.checks);
            setConfigs(results);
            setPassedChecks(checks.length ? (checks.some(check => !check.passed) ? 'no' : 'yes') : 'empty');
        } catch (error) {
            setConfigs({});
            setPassedChecks('unavailable');
            throw error;
        }
    }

    const resetDiagnostics = async () => {
        const response = await apiFetch({path: '/simplystatic/v1/reset-diagnostics', method: 'POST'});
        parseActionResponse(response);
        return getStatus();
    }

    const isPro = () => {
        if (options.is_multisite) {
            return true;
        }

        if (options.connect) {
            return !!options.connect.is_connected;
        }

        return false;
    }

    const isStudio = () => {
        // Check for any staticX.studio domain (static.studio, static1.studio, static2.studio, static3.studio, static4.studio, etc.)
        if (/(static\d*|onstatic)\.studio/.test(options.home)) {
            return true;
        }

        // Also consider it Studio if the studio helper plugin is active (version_studio is set)
        if (options.version_studio) {
            return true;
        }

        return false;
    }

    // Robustly resolve an integration object by id across array/object shapes
    function getIntegrationById(id) {
        try {
            const list = options && options.integrations;
            if (!list) return null;
            // If it's an array, find by .id
            if (Array.isArray(list)) {
                for (let i = 0; i < list.length; i++) {
                    const it = list[i];
                    if (it && it.id === id) return it;
                }
                return null;
            }
            // Otherwise assume object keyed by id
            return list[id] || null;
        } catch (e) {
            return null;
        }
    }

    const integrationRequiresSaving = (integration) => {
        // Defined per integration in PHP via Integration::$requires_ui_reload
        const integ = getIntegrationById(integration);
        return !!(integ && integ.requires_ui_reload);
    }

    const maybeQueueIntegration = (integration) => {
        if (!integrationRequiresSaving(integration)) {
            return;
        }

        // Already queued.
        if (isQueuedIntegration(integration)) {
            return;
        }

        // Use functional update to avoid mutating state in place
        setQueuedIntegrations(prev => {
            if (prev && prev.indexOf(integration) >= 0) {
                return prev;
            }
            return [ ...(prev || []), integration ];
        });
    }

    const maybeUnqueueIntegration = (integration) => {
        if (!integrationRequiresSaving(integration)) {
            return;
        }

        // Already queued?
        if (!isQueuedIntegration(integration)) {
            return;
        }

        // Use functional update to create a new array without the integration
        setQueuedIntegrations(prev => {
            return (prev || []).filter(id => id !== integration);
        });
    }

    const canRunIntegration = (integration) => {
        if (!isIntegrationActive(integration)) {
            return false;
        }

        if (isQueuedIntegration(integration)) {
            return false;
        }

        return true;
    }

    const isQueuedIntegration = (integration) => {
        return queuedIntegrations.indexOf(integration) >= 0;
    }

    const isIntegrationActive = (integration) => {
        let integrations = settings.integrations;

        if (false === integrations || !integrations || !Array.isArray(integrations)) {
            return false;
        }

        if (integrations.indexOf(integration) >= 0) {
            return true;
        }

        return false;
    }

  useInterval(() => {
      setIsDelayed(isDelayed - 1);
    }, isDelayed > 0 ? 1000 : null);


    const needsStatusPoll = isStarting || isRunning || isPaused || isDelayed || isRollbackRunning || statusAvailability === 'unavailable';
    useInterval(checkIfRunning, options.can_generate !== false && needsStatusPoll ? (isStarting ? 1500 : 5000) : null);

    // Removed legacy redirect marker handler; router uses 'ss-initial-page' on bootstrap

    useEffect(() => {
        // If current_settings is available in the options object, use it instead of fetching from the API
        if (options.current_settings) {
            settingsRef.current = options.current_settings;
            setSettings(options.current_settings);
        } else {
            // Fallback to fetching from the API if current_settings is not available
            getSettings();
        }
		if (options.can_view_diagnostics) {
			getStatus().catch(() => {});
		}
        if (options.can_generate !== false) checkIfRunning();
    }, []);

    return (
        <SettingsContext.Provider
            value={{
                settings,
                configs,
                passedChecks,
                checkIfRunning,
                statusAvailability,
                lastExportEnd,
                lastPush,
                updateSetting,
                setSettings,
                saveSettings,
                resetSettings,
                resetDatabase,
                resetBackgroundQueue,
                getSettings,
                updateFromNetwork,
                importSettings,
                migrateSettings,
                resetDiagnostics,
                startPush,
                builds, setBuilds,
                isStarting,
                isRunning,
                setIsRunning,
                isPaused,
                setIsPaused,
                setIsResumed,
                isResumed,
                snapshotRollback,
                setSnapshotRollback,
                isRollbackRunning,
                blogId,
                setBlogId,
                isPro,
                isStudio,
                isIntegrationActive,
                canRunIntegration,
                maybeQueueIntegration,
                maybeUnqueueIntegration,
                isQueuedIntegration,
                getIntegrationById,
                isDelayed
            }}
        >
            {props.children}
        </SettingsContext.Provider>
    );
}

export default SettingsContextProvider;
