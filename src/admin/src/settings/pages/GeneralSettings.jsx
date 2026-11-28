import ProductTags from '../components/ProductTags';
import TargetField from "../components/TargetField";
import SaveSettingsButton from "../components/SaveSettingsButton";
import SettingsSection from "../components/SettingsSection";
import { Button, __experimentalSpacer as Spacer, Notice, TextControl, SelectControl, Flex, FlexItem, ToggleControl, FormTokenField } from "@wordpress/components";
import apiFetch from "@wordpress/api-fetch";
import {useContext, useEffect, useState} from '@wordpress/element';
import {SettingsContext} from "../context/SettingsContext";
import StudioNotice from "../components/StudioNotice";

const {__} = wp.i18n;

function getLinkFormatError(type, scheme, host, path, formats) {
    if (type === 'absolute') {
        if (['https://', 'http://', '//'].includes(scheme) && host && !host.startsWith('/') &&
            !/[\s\\<>"]|%(?![0-9a-f]{2})/i.test(host)) {
            try {
                const url = new URL((scheme === '//' ? 'https:' : '') + scheme + host);
                if (url.host && !/[?#]/.test(host) && !url.username && !url.password) return '';
            } catch {
                // Incomplete addresses are expected while typing.
            }
        }
        return __('Enter the full public address, including http:// or https://.', 'simply-static');
    }
    if (type === 'relative') {
        if (path === '/') {
            return formats.relative_root ? '' : __('For a site at the domain root, choose Absolute URLs.', 'simply-static');
        }
        try {
            const decoded = decodeURIComponent(path);
            if (/^\/[^/]/.test(path) && !/[\s<>"]/.test(path) && !/^\/\/|[?#\\\x00-\x1f\x7f]|(?:^|\/)\.{1,2}(?:\/|$)/.test(decoded)) return '';
        } catch {
            // A malformed percent escape is not a valid subdirectory.
        }
        return __('Enter a subdirectory beginning with /, such as /blog/.', 'simply-static');
    }
    if (type === 'offline' && !formats.offline) {
        return __('This site uses a legacy offline format. Choose a link format to update these settings.', 'simply-static');
    }
    return '';
}

function GeneralSettings() {
    const {
        settings,
        updateSetting,
        isPro,
        isRunning,
        setIsRunning,
        isStudio
    } = useContext(SettingsContext);
    const proEnabled = options.plan === 'pro' && isPro();

    const [useForms, setUseForms] = useState(false);
    const [forceURLReplacement, setForceURLReplacement] = useState(false);
    const [hasCopied, setHasCopied] = useState(false);
    const [generate404, setGenerate404] = useState(false);
    const [enableEnhancedCrawl, setEnableEnhancedCrawl] = useState(false);
    const [addFeeds, setAddFeeds] = useState(false);
    const [addRestApi, setAddRestApi] = useState(false);
    const [crawlers, setCrawlers] = useState([]);
    const [selectedCrawlers, setSelectedCrawlers] = useState([]);
    const [apiError, setApiError] = useState(null);
    const [postTypes, setPostTypes] = useState([]);
    const [selectedPostTypes, setSelectedPostTypes] = useState([]);
    const [postTypesApiError, setPostTypesApiError] = useState(null);

    // Plugins/Themes for Enhanced Crawl
    const [plugins, setPlugins] = useState([]);
    const [selectedPlugins, setSelectedPlugins] = useState([]);
    const [pluginsApiError, setPluginsApiError] = useState(null);
    const [themes, setThemes] = useState([]);
    const [selectedThemes, setSelectedThemes] = useState([]);
    const [themesApiError, setThemesApiError] = useState(null);

    const [pages, setPages] = useState([]);

    // Function to fetch crawlers from API
    const fetchCrawlers = () => {
        // Reset API error
        setApiError(null);

        apiFetch({
            path: '/simplystatic/v1/crawlers',
            // Use raw: true to get the raw response
            parse: true
        })
            .then(response => {

                // Check if response is a string (JSON) and try to parse it
                if (typeof response === 'string') {
                    try {
                        response = JSON.parse(response);
                    } catch (e) {
                        setApiError('Error parsing API response: ' + e.message);
                        return;
                    }
                }

                if (response && response.data && response.data.length > 0) {
                    // Only show crawlers that can currently run (dependencies satisfied)
                    const crawlersData = response.data.filter(crawler => crawler.can_run);
                    setCrawlers(crawlersData);

                    // If no crawlers are selected or settings.crawlers is not an array, select defaults by active flag
                    // This ensures that if active_crawlers is empty (like when it's enabled for the first time),
                    // only crawlers active by default are added by default
                    if (!settings.crawlers || !Array.isArray(settings.crawlers) || settings.crawlers.length === 0) {
                        const defaultCrawlerIds = crawlersData.filter(crawler => crawler.active).map(crawler => crawler.id);
                        setSelectedCrawlers(defaultCrawlerIds);
                        updateSetting('crawlers', defaultCrawlerIds);
                    } else if (Array.isArray(settings.crawlers)) {

                        // Ensure all selected crawlers exist in the allowed crawlers list
                        const validCrawlerIds = settings.crawlers.filter(id =>
                            crawlersData.some(crawler => crawler.id === id)
                        );

                        // If no valid crawlers are selected, select all allowed by default
                        if (validCrawlerIds.length === 0) {
                            const allCrawlerIds = crawlersData.map(crawler => crawler.id);
                            setSelectedCrawlers(allCrawlerIds);
                            updateSetting('crawlers', allCrawlerIds);
                        } else {
                            setSelectedCrawlers(validCrawlerIds);
                        }
                    }
                } else {
                    setApiError('Invalid API response structure or empty crawlers array');
                }
            })
            .catch(error => {
                setApiError('Error fetching crawlers: ' + (error.message || 'Unknown error'));
            });
    };

    // Function to fetch post types from API
    const fetchPostTypes = () => {
        // Reset API error
        setPostTypesApiError(null);

        apiFetch({
            path: '/simplystatic/v1/post-types',
            parse: true
        })
            .then(response => {
                // Check if response is a string (JSON) and try to parse it
                if (typeof response === 'string') {
                    try {
                        response = JSON.parse(response);
                    } catch (e) {
                        setPostTypesApiError('Error parsing API response: ' + e.message);
                        return;
                    }
                }

                if (response && response.data && response.data.length > 0) {
                    setPostTypes(response.data);
                } else {
                    setPostTypesApiError('Invalid API response structure or empty post types array');
                }
            })
            .catch(error => {
                setPostTypesApiError('Error fetching post types: ' + (error.message || 'Unknown error'));
            });
    };

    // Fetch plugins
    const fetchPlugins = () => {
        setPluginsApiError(null);
        apiFetch({path: '/simplystatic/v1/active-plugins', parse: true})
            .then(response => {
                if (typeof response === 'string') {
                    response = JSON.parse(response);
                }
                const list = Array.isArray(response?.data) ? response.data : [];
                setPlugins(list);
                // Initialize selection default to all
                const saved = Array.isArray(settings.plugins_to_include) ? settings.plugins_to_include : [];
                const allSlugs = list.map(p => p.slug);
                const valid = saved.filter(slug => allSlugs.includes(slug));
                let initial = valid.length > 0 ? valid : allSlugs;
                // Ensure required plugins are always included.
                const requiredSlugs = list.filter(p => p.required).map(p => p.slug);
                requiredSlugs.forEach(slug => {
                    if (!initial.includes(slug)) {
                        initial = [...initial, slug];
                    }
                });
                setSelectedPlugins(initial);
                updateSetting('plugins_to_include', initial);
            })
            .catch(error => setPluginsApiError(error?.message || 'Unknown error'));
    };

    // Fetch themes
    const fetchThemes = () => {
        setThemesApiError(null);
        apiFetch({path: '/simplystatic/v1/active-themes', parse: true})
            .then(response => {
                if (typeof response === 'string') {
                    response = JSON.parse(response);
                }
                const list = Array.isArray(response?.data) ? response.data : [];
                setThemes(list);
                const saved = Array.isArray(settings.themes_to_include) ? settings.themes_to_include : [];
                const allSlugs = list.map(t => t.slug);
                const valid = saved.filter(slug => allSlugs.includes(slug));
                const initial = valid.length > 0 ? valid : allSlugs;
                setSelectedThemes(initial);
                updateSetting('themes_to_include', initial);
            })
            .catch(error => setThemesApiError(error?.message || 'Unknown error'));
    };

    // Fetch crawlers and post types when component mounts
    // We intentionally use an empty dependency array to ensure this only runs once
    // when the component mounts, not on every settings change
    useEffect(() => {
        fetchCrawlers();
        fetchPostTypes();
        fetchPlugins();
        fetchThemes();
        // Fetch pages for optional 404 selection
        apiFetch({path: '/simplystatic/v1/pages'}).then((fetched_pages) => {
            let pages = fetched_pages || [];
            // Prepend default option
            pages.unshift({label: __('No page selected', 'simply-static'), value: 0});
            setPages(pages);
        }).catch(() => {
            setPages([]);
        });
    }, []);

    useEffect(() => {
        if (settings.use_forms || settings.use_comments) {
            setUseForms(true);
        }

        if (settings.force_replace_url) {
            setForceURLReplacement(settings.force_replace_url);
        }

        if (settings.generate_404) {
            setGenerate404(settings.generate_404);
        }

        if (settings.add_feeds) {
            setAddFeeds(settings.add_feeds);
        }

        if (settings.add_rest_api) {
            setAddRestApi(settings.add_rest_api);
        }

        if (settings.smart_crawl) {
            setEnableEnhancedCrawl(settings.smart_crawl);
        }

        if (settings.crawlers) {
            setSelectedCrawlers(settings.crawlers);
        }

    }, [settings]);

    useEffect(() => {
        if (!postTypes.length || !Object.keys(settings).length) {
            return;
        }

        const allPostTypeIds = postTypes.map(postType => postType.name);
        const savedPostTypes = Array.isArray(settings.post_types) ? settings.post_types : null;
        const validPostTypeIds = (savedPostTypes || []).filter(name =>
            postTypes.some(postType => postType.name === name)
        );
        const hasConfiguredPostTypes = !!settings.post_types_configured;
        const shouldShowDefaultPostTypes = !savedPostTypes || (!hasConfiguredPostTypes && !savedPostTypes.length);
        const selectedPostTypeIds = shouldShowDefaultPostTypes ? allPostTypeIds : validPostTypeIds;

        setSelectedPostTypes(selectedPostTypeIds);

        if (savedPostTypes && savedPostTypes.length !== validPostTypeIds.length) {
            updateSetting('post_types', validPostTypeIds);
            updateSetting('post_types_configured', true);
        }
    }, [postTypes, settings.post_types, settings.post_types_configured]);

    const formats = options.link_formats || {};
    const replaceType = settings.destination_url_type || 'absolute';
    const host = settings.destination_host ?? '';
    const scheme = settings.destination_scheme ?? '';
    const address = scheme + host;
    const path = settings.relative_path || '';
    const choices = [
        [ 'absolute', __('Absolute URLs', 'simply-static'), __('Use the full public address of your static site.', 'simply-static') ],
        [ 'relative', __('Relative path', 'simply-static'), formats.relative_root
            ? __('Publish with paths relative to your domain.', 'simply-static')
            : __('Only for sites published in a subdirectory, such as /blog/.', 'simply-static') ],
    ];
    if (formats.offline) choices.push([ 'offline', __('Offline usage', 'simply-static'), __('Open the files on your computer.', 'simply-static') ]);

    function updateAddress(value) {
        const prefix = value.match(/^(?:https?:)?\/\//i)?.[0] || '';
        updateSetting('destination_scheme', prefix.toLowerCase());
        updateSetting('destination_host', value.slice(prefix.length));
    }
    function selectFormat(value) {
        updateSetting('destination_url_type', value);
        if (value === 'absolute' && !host) updateAddress(options.home);
    }

    const linkError = !isStudio() && Object.keys(settings).length
        ? getLinkFormatError(replaceType, scheme, host, path, formats)
        : '';

    return (<div className="inner-settings ss-panel-list">
        <SettingsSection title={ __('Replacing URLs', 'simply-static') } hint={__('Choose how links work on the exported site.', 'simply-static')} initiallyOpen>
                {isStudio() &&
                    <StudioNotice
                        heading={__('URL replacement is handled by Studio', 'simply-static')}
                    >
                        <p>{__('Studio manages the public URL for this environment automatically, so you do not need to configure replacement URLs manually.', 'simply-static')}</p>
                    </StudioNotice>
                }
                <fieldset className="ss-choice-field" disabled={isStudio()}>
                    <legend>{__('Link format', 'simply-static')}</legend>
                    <div className="ss-choices">
                        {choices.map(([value, label, hint]) => <label key={value}>
                            <input type="radio" name="ss-link-format" value={value} checked={replaceType === value}
                                onChange={() => selectFormat(value)} />
                            <span><strong>{label}</strong><small>{hint}</small></span>
                        </label>)}
                    </div>
                </fieldset>
                {replaceType === 'absolute' &&
                    <TextControl label={__('Static site URL', 'simply-static')} type="text"
                        placeholder={options.home} disabled={isStudio()} value={address} aria-invalid={!!linkError}
                        __next40pxDefaultSize __nextHasNoMarginBottom onChange={updateAddress}
                        help={__('Enter the address visitors will use, including any subdirectory.', 'simply-static')} />
                }
                {replaceType === 'relative' &&
                    <TextControl label={__('Subdirectory path', 'simply-static')} type="text"
                        placeholder="/blog/" disabled={isStudio()} value={path} aria-invalid={!!linkError}
                        __next40pxDefaultSize __nextHasNoMarginBottom onChange={value => updateSetting('relative_path', value)}
                        help={formats.relative_root ? __('Enter the public subdirectory, or / for the domain root.', 'simply-static')
                            : __('For example.com/blog/, enter /blog/. For example.com itself, choose Absolute URLs.', 'simply-static')} />
                }
                {linkError && <Notice status="warning" isDismissible={false}>{linkError}</Notice>}
                {!useForms &&
                    <ToggleControl
                        label={__('Force URL replacements', 'simply-static')}
                        __nextHasNoMarginBottom
                        disabled={isStudio()}
                        help={
                            forceURLReplacement
                                ? __('Replace all occurrences of the WordPress URL with the static URL (includes inline CSS and JS).', 'simply-static')
                                : __('Replace only occurrences of the WordPress URL that match our tag list.', 'simply-static')
                        }
                        checked={forceURLReplacement}
                        onChange={(value) => {
                            setForceURLReplacement(value);
                            updateSetting('force_replace_url', value);
                        }}
                    />
                }
            </SettingsSection>

        <SettingsSection title={ __('Enhanced Crawl', 'simply-static') } hint={__('Find pages and assets through WordPress.', 'simply-static')}>
                <p>{__('Use this when linked pages alone leave content out of an export. Choose the content types and assets to discover below.', 'simply-static')}</p>
                <ToggleControl
                    __nextHasNoMarginBottom
                    label={
                        <>
                            {__('Enable Enhanced Crawl', 'simply-static')}
                        </>
                    }
                    help={
                        enableEnhancedCrawl
                            ? __('Find pages and files via Enhanced Crawl.', 'simply-static')
                            : __('Don\'t find pages and files via Enhanced Crawl.', 'simply-static')
                    }
                    checked={enableEnhancedCrawl}
                    onChange={(value) => {
                        setEnableEnhancedCrawl(value);
                        updateSetting('smart_crawl', value);
                    }}
                />

                {enableEnhancedCrawl && (
                    <>
                        <Spacer margin={2}/>
                        {apiError && (
                            <>
                                <Notice status="error" isDismissible={false}>
                                    {__('Error loading crawlers: ', 'simply-static')} {apiError}
                                </Notice>
                                <Spacer margin={2}/>
                            </>
                        )}
                        {crawlers.length > 0 ? (
                            <>
                                <FormTokenField
                                    label={__('Active Crawlers', 'simply-static')}
                                    __next40pxDefaultSize
                                    __nextHasNoMarginBottom
                                    value={selectedCrawlers.map(id => {
                                        const crawler = crawlers.find(c => c.id === id);
                                        return crawler ? crawler.name : id;
                                    })}
                                    suggestions={crawlers.map(crawler => crawler.name)}
                                    onChange={(value) => {
                                        // Convert names to IDs for storage, and only allow known/available crawlers
                                        const selectedIds = value.map(name => {
                                            // First try to find an exact match
                                            let crawler = crawlers.find(c => c.name === name);

                                            // If no exact match, try case-insensitive match
                                            if (!crawler) {
                                                crawler = crawlers.find(c =>
                                                    c.name.toLowerCase() === (name || '').toLowerCase()
                                                );
                                            }

                                            // If still no match, check if it's already an ID
                                            if (!crawler) {
                                                crawler = crawlers.find(c => c.id === name);
                                            }

                                            return crawler ? crawler.id : null;
                                        }).filter(id => !!id && crawlers.some(c => c.id === id));
                                        setSelectedCrawlers(selectedIds);
                                        updateSetting('crawlers', selectedIds);
                                    }}
                                    help={__('Select which crawlers to activate. If none selected, all crawlers will be active by default.', 'simply-static')}
                                    tokenizeOnSpace={false}
                                    __experimentalExpandOnFocus={true}
                                    __experimentalShowHowTo={false}
                                    maxSuggestions={100}
                                    className="horizontal-token-field"
                                />
                                <Spacer margin={2}/>
                                {/* Show post types selection only when Post Type URLs crawler is active */}
                                {selectedCrawlers.includes('post_type') && (
                                    <>
                                        <Spacer margin={2}/>
                                        {postTypesApiError && (
                                            <>
                                                <Notice status="error" isDismissible={false}>
                                                    {__('Error loading post types: ', 'simply-static')} {postTypesApiError}
                                                </Notice>
                                                <Spacer margin={2}/>
                                            </>
                                        )}
                                        {postTypes.length > 0 ? (
                                            <>
                                                <FormTokenField
                                                    label={__('Post Types to Include', 'simply-static')}
                                                    __next40pxDefaultSize
                                                    __nextHasNoMarginBottom
                                                    value={Array.isArray(selectedPostTypes) ? selectedPostTypes.map(name => {
                                                        const postType = postTypes.find(pt => pt.name === name);
                                                        return postType ? postType.label : name;
                                                    }) : []}
                                                    suggestions={postTypes.map(postType => postType.label)}
                                                    onChange={(value) => {
                                                        // Convert labels to names for storage
                                                        const selectedNames = value.map(label => {
                                                            // First try to find an exact match
                                                            let postType = postTypes.find(pt => pt.label === label);

                                                            // If no exact match, try case-insensitive match
                                                            if (!postType) {
                                                                postType = postTypes.find(pt =>
                                                                    pt.label.toLowerCase() === label.toLowerCase()
                                                                );
                                                            }

                                                            // If still no match, check if it's already a name
                                                            if (!postType) {
                                                                postType = postTypes.find(pt => pt.name === label);
                                                            }

                                                            return postType ? postType.name : null;
                                                        }).filter(Boolean);
                                                        setSelectedPostTypes(selectedNames);
                                                        updateSetting('post_types', selectedNames);
                                                        updateSetting('post_types_configured', true);
                                                    }}
                                                    help={__('Select which post types to include in the static export. All public post types are selected by default.', 'simply-static')}
                                                    tokenizeOnSpace={false}
                                                    __experimentalExpandOnFocus={true}
                                                    __experimentalShowHowTo={false}
                                                    maxSuggestions={100}
                                                    className="horizontal-token-field"
                                                />
                                                <Spacer margin={2}/>
                                            </>
                                        ) : (
                                            <p>{__('Loading post types...', 'simply-static')}</p>
                                        )}
                                    </>
                                )}
                                {selectedCrawlers.includes('plugin_assets') && (
                                    <>
                                        {pluginsApiError && (
                                            <>
                                                <Notice status="error" isDismissible={false}>
                                                    {__('Error loading plugins: ', 'simply-static')} {pluginsApiError}
                                                </Notice>
                                                <Spacer margin={2}/>
                                            </>
                                        )}
                                        {plugins.length > 0 ? (
                                            <>
                                                <FormTokenField
                                                    label={__('Plugins to Include', 'simply-static')}
                                                    __next40pxDefaultSize
                                                    __nextHasNoMarginBottom
                                                    disabled={!proEnabled}
                                                    value={Array.isArray(selectedPlugins) ? selectedPlugins.map(slug => {
                                                        const pl = plugins.find(p => p.slug === slug);
                                                        return pl ? pl.label : slug;
                                                    }) : []}
                                                    suggestions={plugins.map(p => p.label)}
                                                    onChange={(value) => {
                                                        let selected = value.map(label => {
                                                            let pl = plugins.find(p => p.label === label) || plugins.find(p => p.label.toLowerCase() === String(label).toLowerCase()) || plugins.find(p => p.slug === label);
                                                            return pl ? pl.slug : label;
                                                        });
                                                        // Re-add required plugins that cannot be removed.
                                                        const requiredSlugs = plugins.filter(p => p.required).map(p => p.slug);
                                                        requiredSlugs.forEach(slug => {
                                                            if (!selected.includes(slug)) {
                                                                selected = [...selected, slug];
                                                            }
                                                        });
                                                        setSelectedPlugins(selected);
                                                        updateSetting('plugins_to_include', selected);
                                                    }}
                                                    help={__('Select which active plugins to include. All active plugins are included by default; remove tokens to exclude them.', 'simply-static')}
                                                    tokenizeOnSpace={false}
                                                    __experimentalExpandOnFocus={true}
                                                    __experimentalShowHowTo={false}
                                                    maxSuggestions={100}
                                                    className="horizontal-token-field"
                                                />
                                                {!proEnabled && (
                                                    <ProductTags products="both" />
                                                )}
                                            </>
                                        ) : (
                                            <p>{__('Loading plugins...', 'simply-static')}</p>
                                        )}
                                    </>
                                )}
                                {selectedCrawlers.includes('theme_assets') && (
                                    <>
                                        {themesApiError && (
                                            <>
                                                <Notice status="error" isDismissible={false}>
                                                    {__('Error loading themes: ', 'simply-static')} {themesApiError}
                                                </Notice>
                                                <Spacer margin={2}/>
                                            </>
                                        )}
                                        {themes.length > 0 ? (
                                            <>
                                                {proEnabled &&
                                                    <Spacer margin={"5px"}/>
                                                }
                                                <FormTokenField
                                                    label={__('Themes to Include', 'simply-static')}
                                                    __next40pxDefaultSize
                                                    __nextHasNoMarginBottom
                                                    disabled={!proEnabled}
                                                    value={Array.isArray(selectedThemes) ? selectedThemes.map(slug => {
                                                        const th = themes.find(t => t.slug === slug);
                                                        return th ? th.label : slug;
                                                    }) : []}
                                                    suggestions={themes.map(t => t.label)}
                                                    onChange={(value) => {
                                                        const selected = value.map(label => {
                                                            let th = themes.find(t => t.label === label) || themes.find(t => t.label.toLowerCase() === String(label).toLowerCase()) || themes.find(t => t.slug === label);
                                                            return th ? th.slug : label;
                                                        });
                                                        setSelectedThemes(selected);
                                                        updateSetting('themes_to_include', selected);
                                                    }}
                                                    help={__('Select which theme(s) to include. The active theme and parent (if any) are included by default; remove tokens to exclude them.', 'simply-static')}
                                                    tokenizeOnSpace={false}
                                                    __experimentalExpandOnFocus={true}
                                                    __experimentalShowHowTo={false}
                                                    maxSuggestions={100}
                                                    className="horizontal-token-field"
                                                />
                                                {!proEnabled && (
                                                    <ProductTags products="both" />
                                                )}
                                                <Spacer margin={2}/>
                                            </>
                                        ) : (
                                            <p>{__('Loading themes...', 'simply-static')}</p>
                                        )}
                                    </>
                                )}
                                <div className="crawler-descriptions">
                                    {crawlers.map(crawler => (
                                        <div key={crawler.id} className="crawler-description">
                                            <Flex>
                                                <FlexItem className={"crawler-name"}>
                                                    <strong>{crawler.name}:</strong>
                                                </FlexItem>
                                                <FlexItem>
                                                    {crawler.description}
                                                </FlexItem>
                                            </Flex>
                                        </div>
                                    ))}
                                </div>
                            </>
                        ) : (
                            <p>{__('Loading crawlers...', 'simply-static')}</p>
                        )}
                    </>
                )}
            </SettingsSection>

        <SettingsSection title={ __('404', 'simply-static') } hint={__('Choose what visitors see at a missing URL.', 'simply-static')}>
                <ToggleControl
                    __nextHasNoMarginBottom
                    label={
                        <>
                            {__('Generate 404 Page?', 'simply-static')}
                        </>
                    }
                    help={
                        generate404
                            ? __('Generate a 404 page based on your theme template.', 'simply-static')
                            : __('Don\'t generate a 404 page.', 'simply-static')
                    }
                    checked={generate404}
                    onChange={(value) => {
                        setGenerate404(value);
                        updateSetting('generate_404', value);
                    }}
                />

                {generate404 && (
                    <>
                        { !proEnabled && <ProductTags products="both" /> }
                        <SelectControl
                            label={__('Custom 404 page (optional)', 'simply-static')}
                            value={settings.custom_404_page ?? 0}
                            __next40pxDefaultSize
                            __nextHasNoMarginBottom
                            options={pages}
                            disabled={!proEnabled}
                            onChange={(pageId) => {
                                updateSetting('custom_404_page', pageId);
                            }}
                            help={__('If selected, Simply Static will use the content of this page for the 404 page instead of the theme default.', 'simply-static')}
                        />
                        {proEnabled && (
                            <Button
                                variant="secondary"
                                disabled={isRunning}
                                isBusy={isRunning}
                                onClick={() => {
                                    // Trigger 404-only export via REST
                                    if (isRunning) {
                                        return;
                                    }
                                    setIsRunning(true);
                                    apiFetch({
                                        path: '/simplystatic/v1/export-404',
                                        method: 'POST',
                                    }).then(resp => {
                                        try {
                                            if (resp && resp.success === false && resp.message) {
                                                alert(resp.message);
                                            } else {
                                                // Reload to reflect new status/progress
                                                window.location.reload();
                                            }
                                        } catch (e) {
                                            // Fallback reload
                                            window.location.reload();
                                        }
                                    }).catch(() => {
                                        // Reset running flag on error
                                        setIsRunning(false);
                                        alert(__('Failed to start 404 push.', 'simply-static'));
                                    });
                                }}
                            >
                                {__('Push 404 Page', 'simply-static')}
                            </Button>
                        )}
                    </>
                )}
            </SettingsSection>

        <SettingsSection title={ __('Include', 'simply-static') } hint={__('Add pages, files, and feeds to the export.', 'simply-static')}>
                <TargetField id="ss-additional-urls" kind="urls"
                    regexExample={'/\\/blog\\/.*$/i'}
                    label={__('Additional URLs', 'simply-static')}
                    placeholder={options.home + "/hidden-page/\n/\\/blog\\/.*$/i "}
                    help={__('Find a published page, enter a URL, or add a regex.', 'simply-static')}
                    value={settings.additional_urls}
                    onChange={(value) => {
                        updateSetting('additional_urls', value);
                    }}
                />
                <TargetField id="ss-additional-files" kind="files"
                    regexExample={'/\\.pdf$/i'}
                    label={__('Additional Files and Directories', 'simply-static')}
                    placeholder={options.home_path + "additional-directory/\n" + options.home_path + "additional-file.html\n/\\.pdf$/i"}
                    help={__('Find a media file or folder, enter an absolute path, or add a regex.', 'simply-static')}
                    value={settings.additional_files}
                    onChange={(value) => {
                        updateSetting('additional_files', value);
                    }}
                />
                <Button
                    variant="secondary"
                    onClick={() => {
                        try {
                            navigator.clipboard.writeText(options.home_path);
                            setHasCopied(true);
                            setTimeout(() => setHasCopied(false), 1500);
                        } catch (e) {
                            console.error('Clipboard copy failed', e);
                        }
                    }}
                >
                    {hasCopied ? __('Copied home path', 'simply-static') : __('Copy home path', 'simply-static')}
                </Button>
                <ToggleControl
                    __nextHasNoMarginBottom
                    label={
                        <>
                            {__('Include RSS Feeds?', 'simply-static')}
                        </>
                    }
                    help={
                        addFeeds
                            ? __('Include feed URLs of all your posts.', 'simply-static')
                            : __('Don\'t include feed URLs for all your posts.', 'simply-static')
                    }
                    checked={addFeeds}
                    onChange={(value) => {
                        setAddFeeds(value);
                        updateSetting('add_feeds', value);
                    }}
                />
                <ToggleControl
                    __nextHasNoMarginBottom
                    label={
                        <>
                            {__('Include Rest API?', 'simply-static')}
                        </>
                    }
                    help={
                        addRestApi
                            ? __('Include all Rest API endpoints as JSON files.', 'simply-static')
                            : __('Don\'t include Rest API endpoints as JSON files.', 'simply-static')
                    }
                    checked={addRestApi}
                    onChange={(value) => {
                        setAddRestApi(value);
                        updateSetting('add_rest_api', value);
                    }}
                />
            </SettingsSection>

        <SettingsSection title={ __('Exclude', 'simply-static') } hint={__('Leave specific URLs or files out of the export.', 'simply-static')}>
                <TargetField id="ss-urls-to-exclude" kind="urls"
                    regexExample={'/\\/blog\\/.*$/i'}
                    label={__('URLs to exclude', 'simply-static')}
                    placeholder={"/some-directory/\n.jpg\n/\\.(pdf|zip)$/i\n/\\/private\\/.*/"}
                    help={__('Find a page, enter part of a URL, or add a regex to exclude matching URLs.', 'simply-static')}
                    value={settings.urls_to_exclude}
                    onChange={(value) => {
                        updateSetting('urls_to_exclude', value);
                    }}
                />
            </SettingsSection>

        <div className={"save-settings"}>
            <SaveSettingsButton disabled={!!linkError} />
        </div>
    </div>)
}

export default GeneralSettings;
