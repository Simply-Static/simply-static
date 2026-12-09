import ProductTags from './ProductTags';
import StudioIcon from './StudioIcon';
import {
    Animate,
    Button,
    Notice,
    SelectControl
} from "@wordpress/components";
import {useContext, useEffect, useRef, useState} from "@wordpress/element";
import {SettingsContext} from "../context/SettingsContext";
import GenerateButtons from "./GenerateButtons";
import apiFetch from "@wordpress/api-fetch";
import useInterval from "../../hooks/useInterval";
import {getExportStartErrorMessage, getRollbackConflict} from "../utils/export";

const {__} = wp.i18n;

const getSafeArchiveActionMessage = ( message, fallbackMessage ) => {
    return 'string' === typeof message && message.trim() ? message.trim() : fallbackMessage;
};

export const parseArchiveActionResponse = ( response, fallbackMessage ) => {
    let parsed = response;

    if ( 'string' === typeof response ) {
        try {
            parsed = JSON.parse( response );
        } catch ( error ) {
            throw new Error( fallbackMessage );
        }
    }

    if ( !parsed || 'object' !== typeof parsed || Array.isArray( parsed ) ) {
        throw new Error( fallbackMessage );
    }

    const status = Number( parsed.status );
    if ( !Number.isInteger( status ) || status < 200 || status >= 300 ) {
        throw new Error( getSafeArchiveActionMessage( parsed.message, fallbackMessage ) );
    }

    return parsed;
};

export const getArchiveActionErrorMessage = ( error, fallbackMessage ) => {
    if ( error && error.data ) {
        const dataMessage = getSafeArchiveActionMessage( error.data.message, '' );
        if ( dataMessage ) {
            return dataMessage;
        }
    }

    return getSafeArchiveActionMessage( error && error.message, fallbackMessage );
};

function PublishingControls( { changingEnvironment = false, changes } ) {
    const {
        isStarting,
        startPush,
        builds = options.builds || {},
        isRunning,
        setIsRunning,
        isResumed,
        setIsResumed,
        isPaused,
        setIsPaused,
        blogId,
        updateFromNetwork,
        isPro,
        canRunIntegration,
        isDelayed,
        snapshotRollback,
        setSnapshotRollback,
        isRollbackRunning
    } = useContext(SettingsContext);
    const disabledButton = isStarting || isRunning || isPaused || isRollbackRunning;
    const [selectedCopySite, setSelectedCopySite] = useState('current');
    const [selectablesSites, setSelectableSites] = useState([]);
    const [isUpdatingFromNetwork, setIsUpdatingFromNetwork] = useState(false);
    const [selectedExportType, setSelectedExportType] = useState('export');
    const [canRunExport, setCanRunExport] = useState(true);
    const [isResettingLock, setIsResettingLock] = useState(false);
    const [exportError, setExportError] = useState('');
    const hasAutoSelectedExportType = useRef(false);
    const hasSelectedExportTypeManually = useRef(false);
    const rollbackMessage = snapshotRollback && snapshotRollback.message ? snapshotRollback.message : __('Rollback in progress. Simply Static export actions are locked until the rollback has finished.', 'simply-static');
    const rollbackProgress = snapshotRollback && snapshotRollback.progress ? snapshotRollback.progress : {};
    const rollbackProgressText = rollbackProgress.label
        ? `${rollbackProgress.label}${rollbackProgress.total ? ` (${rollbackProgress.percent || 0}%, ${rollbackProgress.completed || 0}/${rollbackProgress.total})` : ''}`
        : rollbackMessage;


    const resetExportLock = () => {
        setIsResettingLock(true);
        apiFetch({
            path: '/simplystatic/v1/reset-export-lock',
            method: 'POST'
        }).then(() => {
            setCanRunExport(true);
		}).catch(() => {
			setCanRunExport(false);
		}).finally(() => {
			setIsResettingLock(false);
		});
    }

	const checkIfCanRun = () => {
		if (!options.is_multisite) {
			return;
		}
            apiFetch({
                path: '/simplystatic/v1/check-can-run',
                method: 'GET'
		}).then(resp => {
			var json = JSON.parse(resp);

                if (json.can_run) {
                    setCanRunExport(true);
                } else {
                    setCanRunExport(false);
                }
            }).catch(() => {});
	}

	useInterval(() => {
            checkIfCanRun();
	}, options.is_multisite && !isRunning ? 100000 : null);

	useEffect(() => {
		if (options.is_multisite) {
            checkIfCanRun();
		}
	}, []);

    useEffect(() => {
        if (options.selectable_sites && !options.is_network && options.is_multisite) {
            let sites = options.selectable_sites
                .slice()
                .sort(function(a, b) { return (a.name || '').localeCompare(b.name || ''); })
                .map(function (site) {
                    return {label: `${site.name} (#${site.blog_id})`, value: site.blog_id}
                });

            sites.unshift({label: __('Use current settings', 'simply-static'), value: 'current'});
            setSelectableSites(sites);
        }

    }, [options.selectable_sites, options.is_network, options.is_multisite]);

    // A site-wide change always takes priority over a previously selected incremental push.
    useEffect(() => {
        if (changes.fullRequired) {
            setSelectedExportType(previous => previous === 'update' ? 'export' : previous);
        }
        if (changes.state === 'loading' || hasSelectedExportTypeManually.current) return;
        if (!hasAutoSelectedExportType.current) {
            const incremental = changes.total > 0 && !changes.lastExportFailed && !changes.fullRequired && options.plan === 'pro' && isPro();
            setSelectedExportType(incremental ? 'update' : 'export');
            hasAutoSelectedExportType.current = true;
        } else if (changes.total === 0) {
            setSelectedExportType(previous => previous === 'update' ? 'export' : previous);
        }
    }, [changes.state, changes.total, changes.fullRequired, changes.lastExportFailed]);

    const startExport = () => {
        setExportError('');
        if (isRollbackRunning) {
            alert(rollbackMessage);
            return;
        }

        const languagePrefix = 'language:';
        const isLanguageExport = selectedExportType.startsWith(languagePrefix);
        return startPush({
            blog_id: blogId,
            type: isLanguageExport ? 'export' : selectedExportType,
            language: isLanguageExport ? selectedExportType.slice(languagePrefix.length) : '',
        }).catch(error => {
            const rollback = getRollbackConflict(error?.data || error);
            const message = getExportStartErrorMessage(error,
                __('The export could not be started. Please try again.', 'simply-static'), rollbackMessage);
            if (rollback) setSnapshotRollback({ ...rollback, status: rollback, message });
            setExportError(message);
            alert(message);
        });
    };

    const runArchiveAction = ( path, onSuccess, fallbackMessage ) => {
        return apiFetch({
            path,
            method: 'POST',
            data: {
                'blog_id': blogId,
            }
        }).then(resp => {
            parseArchiveActionResponse( resp, fallbackMessage );
            onSuccess();
            return true;
        }).catch(error => {
            // Browser alerts display the message as text, so server-provided markup stays inert.
            alert( getArchiveActionErrorMessage( error, fallbackMessage ) );
            return false;
        });
    };

    const cancelExport = () => {
        const fallbackMessage = __( 'The export could not be cancelled. Please try again.', 'simply-static' );

        return runArchiveAction( '/simplystatic/v1/cancel-export', () => {
            setIsResumed(false);
            setIsPaused(false);
            setIsRunning(false);
        }, fallbackMessage );
    }

    const pauseExport = () => {
        const fallbackMessage = __( 'The export could not be paused. Please try again.', 'simply-static' );

        return runArchiveAction( '/simplystatic/v1/pause-export', () => {
            setIsRunning(false);
            setIsResumed(false);
            setIsPaused(true);
        }, fallbackMessage );
    }

    const resumeExport = () => {
        const fallbackMessage = __( 'The export could not be resumed. Please try again.', 'simply-static' );

        return runArchiveAction( '/simplystatic/v1/resume-export', () => {
            setIsResumed(true);
            setIsPaused(false);
            setIsRunning(true);
        }, fallbackMessage );
    }

    const runUpdateFromNetwork = (blogId) => {
        setIsUpdatingFromNetwork(true);
        const fallbackMessage = __( 'The settings could not be imported. Please try again.', 'simply-static' );

        return Promise.resolve().then(() => {
            // SettingsContext resolves only after the imported settings have been fetched.
            return updateFromNetwork(blogId);
        }).then(() => {
            window.location.reload();
            return true;
        }).catch(error => {
            alert( getArchiveActionErrorMessage( error, fallbackMessage ) );
            return false;
        }).finally(() => {
            setIsUpdatingFromNetwork(false);
        });
    }

    const buildChoices = Object.entries(builds).sort((a, b) => a[1].localeCompare(b[1]));
    const buildOptions = buildChoices.length > 0 && <optgroup label={__('Builds', 'simply-static')}>
        {buildChoices.map(([id, name]) => <option key={id} value={id}>{name}</option>)}
    </optgroup>;
    useEffect(() => {
        if (/^\d+$/.test(selectedExportType) && !builds[selectedExportType]) setSelectedExportType('export');
    }, [builds, selectedExportType]);

    const getLanguageOptions = () => {
        const languages = options.languages || options.multilingual_languages || options.available_languages || [];
        let normalizedLanguages = [];

        if (Array.isArray(languages)) {
            normalizedLanguages = languages.map((language) => {
                if ('string' === typeof language) {
                    return {label: language, value: language};
                }

                return {
                    label: language.label || language.name || language.native_name || language.code || language.slug,
                    value: language.value || language.code || language.slug || language.locale,
                };
            });
        } else {
            normalizedLanguages = Object.keys(languages).map((code) => {
                const language = languages[code];

                return {
                    label: 'string' === typeof language ? language : (language.label || language.name || language.native_name || code),
                    value: 'string' === typeof language ? code : (language.value || language.code || language.slug || language.locale || code),
                };
            });
        }

        normalizedLanguages = normalizedLanguages.filter((language) => language.label && language.value);

        return normalizedLanguages;
    }

    const multilingualIntegration = options.integrations && options.integrations.multilingual ? options.integrations.multilingual : {};
    const canExportLanguages = 'undefined' === typeof options.can_export_languages ? true : options.can_export_languages;
    const canRunMultilingualExport = canExportLanguages && 'pro' === options.plan && isPro() && canRunIntegration('multilingual') && multilingualIntegration.can_run;
    const languageOptions = canRunMultilingualExport ? getLanguageOptions() : [];

    let languageSelectOptions = '';
    if (languageOptions.length) {
        languageSelectOptions = <optgroup label={__('Languages', 'simply-static')}>
            {languageOptions.map((language) => {
                return <option key={language.value} value={`language:${language.value}`}>{language.label}</option>
            })}
        </optgroup>
    }

    useEffect(() => {
        if (!canRunMultilingualExport && selectedExportType.indexOf('language:') === 0) {
            setSelectedExportType('export');
        }
    }, [canRunMultilingualExport, selectedExportType]);

    return <>
        <fieldset className="ss-publish-controls" disabled={ changingEnvironment }>
            <SelectControl
                className={'generate-type'}
                label={__('Export type', 'simply-static')}
                hideLabelFromVision
                value={selectedExportType}
                disabled={disabledButton}
                __next40pxDefaultSize
                __nextHasNoMarginBottom
                onChange={(value) => {
                    hasSelectedExportTypeManually.current = true;
                    setSelectedExportType(value);
                }}
            >
                <option value="export">{__('Full Site', 'simply-static')}</option>
                {'pro' === options.plan && isPro() ?
                    <option value="update" disabled={changes.fullRequired}>{__('Changes Only', 'simply-static')}</option>
                    :
                    <option disabled
                            value="update">{__('Changes Only (Pro or Studio)', 'simply-static')}</option>
                }
                {buildOptions}
                {languageSelectOptions}
            </SelectControl>
            {canRunExport && !isRollbackRunning &&
                <GenerateButtons
                    isStarting={isStarting}
                    canGenerate={!disabledButton}
                    startExport={startExport}
                    cancelExport={cancelExport}
                    pauseExport={pauseExport}
                    resumeExport={resumeExport}
                    isRunning={isRunning}
                    isPaused={isPaused}
                    isResumed={isResumed}
                    isDelayed={isDelayed}
                    buttonLabel={__('Push', 'simply-static')}
                />
            }

            {isRollbackRunning &&
                <>
                    <Button
                        disabled={true}
                        className={'generate rollback-locked-button'}
                    >
                        <StudioIcon name="refresh"/>
                        {__('Rollback in progress', 'simply-static')}
                    </Button>
                </>
            }

            {!isRollbackRunning && !canRunExport && options.is_multisite && <>
                <Button
                    disabled={true}
                    className={'generate'}
                >
                    <StudioIcon name="refresh"/>
                    {__('Push', 'simply-static')}

                </Button>
                <span>{ __( 'Another site is pushing. Queued pushes are available with Pro.', 'simply-static' ) }</span>
                <ProductTags products="pro" placement="header-queued-push" />
                <Button
                    variant={'link'}
                    isBusy={isResettingLock}
                    disabled={isResettingLock}
                    onClick={resetExportLock}
                >
                    { __('Reset push lock', 'simply-static') }
                </Button>
            </>}
        </fieldset>
        <div className="ss-publishing-notices">
            {exportError && <Notice status="error" isDismissible={false}><p>{exportError}</p></Notice>}
            {isRollbackRunning && <Notice status="warning" isDismissible={false}><p>{rollbackProgressText}</p></Notice>}
        </div>
            {options.selectable_sites?.length > 0 && options.can_manage_settings !== false && !options.is_network && options.is_multisite &&
                <details className="ss-network-import">
                    <summary>{__('Import settings', 'simply-static')}</summary><div className="ss-header-popover">
                    <SelectControl
                        label={__('Source site', 'simply-static')}
                        value={selectedCopySite}
                        options={selectablesSites}
                        help={__('Choose a subsite to import settings from.', 'simply-static')}
                        __next40pxDefaultSize
                        __nextHasNoMarginBottom
                        onChange={(blog_id) => {
                            setSelectedCopySite(blog_id);
                        }}
                    />
                    {selectedCopySite !== 'current' &&
                        <Button
                            isPrimary
                            isBusy={isUpdatingFromNetwork}
                            disabled={isUpdatingFromNetwork}
                            onClick={() => {
                                runUpdateFromNetwork(selectedCopySite);
                            }}
                        >
                            {__('Import Settings', 'simply-static')}
                        </Button>
                    }
                    {isUpdatingFromNetwork ?
                        <Animate type="slide-in" options={{origin: 'top'}}>
                            {() => (
                                <Notice status="info" isDismissible={false}
                                        className={"upgrade-network-notice"}>
                                    <p>
                                        {__('Importing settings…', 'simply-static')}
                                    </p>
                                </Notice>
                            )}
                        </Animate>
                        :
                        ''
                    }
                </div></details>
            }
    </>
}

export default PublishingControls;
