import TargetField from "../components/TargetField";
import SaveSettingsButton from "../components/SaveSettingsButton";
import SettingsSection from "../components/SettingsSection";
import { Button, __experimentalSpacer as Spacer, __experimentalNumberControl as NumberControl, Notice, TextControl, SelectControl, ToggleControl, Modal, Flex, FlexItem } from "@wordpress/components";
import {useContext, useEffect, useState} from '@wordpress/element';
import {SettingsContext} from "../context/SettingsContext";

const {__} = wp.i18n;

function SearchSettings() {
    const {settings, updateSetting, isPro} = useContext(SettingsContext);
    const [useSearch, setUseSearch] = useState(false);
    const [searchType, setSearchType] = useState('fuse');
    const [isMetaModalOpen, setMetaModalOpen] = useState(false);
    const openMetaModal = () => setMetaModalOpen(true);
    const closeMetaModal = () => setMetaModalOpen(false);

    useEffect(() => {
        if (Object.prototype.hasOwnProperty.call(settings, 'use_search')) {
            setUseSearch(!!settings.use_search);
        }

        if (settings.search_type) {
            setSearchType(settings.search_type);
        }

    }, [settings]);

    // Derived flag for showing submit-related controls
    // Default is now: submit button disabled by default (false)
    const showSubmit = (settings.search_show_submit ?? settings.search_fuse_show_submit ?? false);

    return (<div className="inner-settings ss-panel-list">
        <SettingsSection title={__('Search', 'simply-static')} hint={__('Let visitors search published content.', 'simply-static')}
            placement="configuration" requires={ (options.plan === 'free' || !isPro()) && 'both' } initiallyOpen>
                <ToggleControl
                    label={__('Use search?', 'simply-static')}
                    __nextHasNoMarginBottom
                    help={__('Build an index so visitors can search without contacting WordPress.', 'simply-static')}
                    disabled={('free' === options.plan || !isPro())}
                    checked={useSearch}
                    onChange={(value) => {
                        setUseSearch(value);
                        updateSetting('use_search', value);
                    }}
                />
                <SelectControl
                    label={__('Search Type', 'simply-static')}
                    value={searchType}
                    help={__('Fuse.js searches a file bundled with the site. Algolia uses a hosted index and needs API credentials.', 'simply-static')}
                    __next40pxDefaultSize
                    __nextHasNoMarginBottom
                    options={[
                        {label: 'Fuse JS', value: 'fuse'},
                        {label: 'Algolia API', value: 'algolia'},
                    ]}
                    onChange={(type) => {
                        setSearchType(type);
                        updateSetting('search_type', type);
                    }}
                />

                {/* Search UI settings (generic keys) — visible when Use Search is enabled, for both Fuse & Algolia */}
                {useSearch && (
                    <>
                        <Spacer margin={3} />
                        <ToggleControl
                            label={__('Use Search Results Page', 'simply-static')}
                            __nextHasNoMarginBottom
                            help={__('Simply Static will create a static search results page and the export will include a special __qs directory.', 'simply-static')}
                            disabled={('free' === options.plan || !isPro())}
                            checked={(settings.use_search_results_page ?? true)}
                            onChange={(value) => {
                                updateSetting('use_search_results_page', value);
                            }}
                        />
                        <Spacer margin={3} />
                        {options.search_display_settings && (
                            <TextControl
                                label={__('Search results heading', 'simply-static')}
                                help={__('Text before the search term in headings added by Simply Static. Leave blank to use the default.', 'simply-static')}
                                __next40pxDefaultSize
                                __nextHasNoMarginBottom
                                disabled={('free' === options.plan || !isPro())}
                                value={settings.search_results_heading ?? ''}
                                onChange={(value) => updateSetting('search_results_heading', value)}
                            />
                        )}
                        <ToggleControl
                            label={__('Use Submit Button', 'simply-static')}
                            __nextHasNoMarginBottom
                            help={__('Show or hide the submit button in the search UI.', 'simply-static')}
                            disabled={('free' === options.plan || !isPro())}
                            checked={(settings.search_show_submit ?? settings.search_fuse_show_submit ?? false)}
                            onChange={(value) => {
                                updateSetting('search_show_submit', value);
                            }}
                        />

                        {showSubmit && (
                            <>
                                <TextControl
                                    label={__('Submit button text', 'simply-static')}
                                    type={"text"}
                                    __next40pxDefaultSize
                                    __nextHasNoMarginBottom
                                    placeholder={__('Search', 'simply-static')}
                                    help={__('Customize the submit button text or HTML (e.g., add an icon).', 'simply-static')}
                                    disabled={('free' === options.plan || !isPro())}
                                    value={settings.search_submit_text ?? settings.search_fuse_submit_text}
                                    onChange={(val) => {
                                        updateSetting('search_submit_text', val);
                                    }}
                                />
                            </>
                        )}

                        <ToggleControl
                            label={__('Show excerpt in suggestions/results', 'simply-static')}
                            __nextHasNoMarginBottom
                            help={__('Enable to display the excerpt below each search suggestion and result item.', 'simply-static')}
                            disabled={('free' === options.plan || !isPro())}
                            checked={(settings.search_show_excerpt ?? false)}
                            onChange={(value) => {
                                updateSetting('search_show_excerpt', value);
                            }}
                        />

                        {/* Input placeholder should be independent of the submit button visibility */}
                        <TextControl
                            label={__('Input placeholder', 'simply-static')}
                            type={"text"}
                            __next40pxDefaultSize
                            __nextHasNoMarginBottom
                            placeholder={__('Search..', 'simply-static')}
                            help={__('Customize the placeholder text for the search input.', 'simply-static')}
                            disabled={('free' === options.plan || !isPro())}
                            value={settings.search_placeholder ?? settings.search_fuse_placeholder}
                            onChange={(val) => {
                                updateSetting('search_placeholder', val);
                            }}
                        />
                    </>
                )}
            </SettingsSection>
        <>
            {isMetaModalOpen && (
                <Modal title={__('How to select data with meta tags', 'simply-static')} onRequestClose={closeMetaModal}>
                    <p>{__('Targeting for excerpt in the meta description tag.', 'simply-static')}</p>
                    <pre>
                            &lt;meta name="description" content="This content is what we want as excerpt" /&gt;
                        </pre>
                    <p>{__('Adding such meta in the excerpt field would be:', 'simply-static')}</p>
                    <pre>
                            description|content
                        </pre>
                    <p>{__('Targeting for title in the property meta tag.', 'simply-static')}</p>
                    <pre>
                            &lt;meta property="og:title" content="This content is what we want as excerpt" /&gt;
                        </pre>
                    <p>{__('Adding such meta in the excerpt field would be:', 'simply-static')}</p>
                    <pre>
                            property|og:title
                        </pre>
                    <p>{__('If the second item (after | ) is not <code>content</code>, we\'ll use it as value of that attribute (<code>property="og:title"</code> in this example) and use <code>content</code> for value.', 'simply-static')}</p>
                    <p><strong>{__('Caution: Use meta tags that exist everywhere for title.', 'simply-static')}</strong>
                    </p>
                </Modal>
            )}

            <SettingsSection title={__('Indexing', 'simply-static')} hint={__('Choose the content visitors can find.', 'simply-static')}
                placement="indexing" requires={ (options.plan === 'free' || !isPro()) && 'both' }>
                    <TextControl
                        label={__('CSS selector for title', 'simply-static')}
                        type={"text"}
                        placeholder={'title'}
                        __next40pxDefaultSize
                        __nextHasNoMarginBottom
                        help={
                            <>
                                {__('Add the CSS selector which contains the title of the page/post', 'simply-static')}{' '}
                                <Button variant={'link'} onClick={openMetaModal}>
                                    {__('Or meta tags. Click for more information.', 'simply-static')}
                                </Button>
                            </>
                        }
                        disabled={('free' === options.plan || !isPro())}
                        value={settings.search_index_title}
                        onChange={(title) => {
                            updateSetting('search_index_title', title);
                        }}
                    />
                    <TextControl
                        label={__('CSS selector for content', 'simply-static')}
                        type={"text"}
                        placeholder={'body'}
                        __next40pxDefaultSize
                        __nextHasNoMarginBottom
                        help={
                            <>
                                {__('Add the CSS selector which contains the content of the page/post.', 'simply-static')}{' '}
                                <Button variant={'link'} onClick={openMetaModal}>
                                    {__('Or meta tags. Click for more information.', 'simply-static')}
                                </Button>
                            </>
                        }
                        disabled={('free' === options.plan || !isPro())}
                        value={settings.search_index_content}
                        onChange={(content) => {
                            updateSetting('search_index_content', content);
                        }}
                    />

                    <TextControl
                        label={__('CSS selector for excerpt', 'simply-static')}
                        type={"text"}
                        placeholder={'.entry-content'}
                        __next40pxDefaultSize
                        __nextHasNoMarginBottom
                        help={
                            <>
                                {__('Add the CSS selector which contains the excerpt of the page/post.', 'simply-static')}{' '}
                                <Button variant={'link'} onClick={openMetaModal}>
                                    {__('Or meta tags. Click for more information.', 'simply-static')}
                                </Button>
                            </>
                        }
                        disabled={('free' === options.plan || !isPro())}
                        value={settings.search_index_excerpt}
                        onChange={(excerpt) => {
                            updateSetting('search_index_excerpt', excerpt);
                        }}
                    />

                    {options.search_display_settings && (
                        <NumberControl
                            label={__('Excerpt length (words)', 'simply-static')}
                            help={__('Maximum words to take from the excerpt selector. Save and run a Full Site push to rebuild the search index.', 'simply-static')}
                            __next40pxDefaultSize
                            __nextHasNoMarginBottom
                            disabled={('free' === options.plan || !isPro())}
                            min={1}
                            step={1}
                            placeholder="20"
                            value={settings.search_excerpt_length ?? 20}
                            onChange={(value) => updateSetting('search_excerpt_length', value)}
                        />
                    )}

                    <TargetField id="ss-search-excludable" kind="urls"
                        label={__('Exclude URLs', 'simply-static')}
                        placeholder={"author\narchive\ncategory"}
                        help={__('Exclude URLs from indexing (one per line). You can use full URLs, parts of a URL, or plain words (such as stop words).', 'simply-static')}
                        disabled={('free' === options.plan || !isPro())}
                        value={settings.search_excludable}
                        onChange={(excludes) => {
                            updateSetting('search_excludable', excludes);
                        }}
                    />
                </SettingsSection>
        </>
        {searchType === 'fuse' &&
            <>

                <SettingsSection title={__('Fuse.js', 'simply-static')} hint={__('Connect the local search index to your theme.', 'simply-static')}
                    placement="fuse-js" requires={ (options.plan === 'free' || !isPro()) && 'both' }>
                        <TextControl
                            label={__('CSS selector', 'simply-static')}
                            type={"text"}
                            __next40pxDefaultSize
                            __nextHasNoMarginBottom
                            help={__('Add the CSS selector for the <form> element that contains your search input field.', 'simply-static')}
                            disabled={('free' === options.plan || !isPro())}
                            value={settings.fuse_selector}
                            onChange={(selector) => {
                                updateSetting('fuse_selector', selector);
                            }}
                        />
                        <Notice status="warning" isDismissible={false}>
                            {__('If you have multiple search elements with different CSS selectors, separate them by a comma (,) such as: .search-form, .custom-search-form', 'simply-static')}
                        </Notice>

                        <NumberControl
                            label={__('Threshold', 'simply-static')}
                            isShiftStepEnabled={ true }
                            step={ 0.1 }
                            min={0.1}
                            max={1}
                            __next40pxDefaultSize
                            __nextHasNoMarginBottom
                            help={__(' A threshold of 0.0 requires a perfect match, a threshold of 1.0 would match anything.', 'simply-static')}
                            disabled={('free' === options.plan || !isPro())}
                            value={settings.fuse_threshold}
                            placeholder={0.1}
                            onChange={(threshold) => {
                                updateSetting('fuse_threshold', threshold);
                            }}
                        />

                        <ToggleControl
                            label={__('Use Extended Search', 'simply-static')}
                            __nextHasNoMarginBottom
                            help={__('Enable Fuse.js extended search operators such as exact match, prefix, suffix, and inverse match.', 'simply-static')}
                            disabled={('free' === options.plan || !isPro())}
                            checked={settings.fuse_use_extended_search}
                            onChange={(value) => {
                                updateSetting('fuse_use_extended_search', value);
                            }}
                        />
                        <ToggleControl
                            label={__('Ignore Location', 'simply-static')}
                            __nextHasNoMarginBottom
                            help={__('When enabled, the search will look for a match anywhere in the string, regardless of position. By default, Fuse.js favors matches near the beginning of a string.', 'simply-static')}
                            disabled={('free' === options.plan || !isPro())}
                            checked={settings.fuse_ignore_location}
                            onChange={(value) => {
                                updateSetting('fuse_ignore_location', value);
                            }}
                        />

                        <h4>{__('Weight', 'simply-static')}</h4>
                        <p>{__('Weighted search allows you to prioritize certain fields in your search results. A higher weight means results matching that field will appear higher in the results list. Default weight is 1.', 'simply-static')}</p>
                        <Spacer margin={3} />
                        <Flex gap={4} align="flex-start" wrap={true}>
                            <FlexItem style={{flex: 1, minWidth: '120px'}}>
                                <NumberControl
                                    label={__('Title Weight', 'simply-static')}
                                    isShiftStepEnabled={ true }
                                    step={ 1 }
                                    min={1}
                                    max={10}
                                    __next40pxDefaultSize
                                    __nextHasNoMarginBottom
                                    disabled={('free' === options.plan || !isPro())}
                                    value={settings.fuse_weight_title ?? 1}
                                    placeholder={1}
                                    onChange={(value) => {
                                        updateSetting('fuse_weight_title', value);
                                    }}
                                />
                            </FlexItem>
                            <FlexItem style={{flex: 1, minWidth: '120px'}}>
                                <NumberControl
                                    label={__('Content Weight', 'simply-static')}
                                    isShiftStepEnabled={ true }
                                    step={ 1 }
                                    min={1}
                                    max={10}
                                    __next40pxDefaultSize
                                    __nextHasNoMarginBottom
                                    disabled={('free' === options.plan || !isPro())}
                                    value={settings.fuse_weight_content ?? 1}
                                    placeholder={1}
                                    onChange={(value) => {
                                        updateSetting('fuse_weight_content', value);
                                    }}
                                />
                            </FlexItem>
                            <FlexItem style={{flex: 1, minWidth: '120px'}}>
                                <NumberControl
                                    label={__('Excerpt Weight', 'simply-static')}
                                    isShiftStepEnabled={ true }
                                    step={ 1 }
                                    min={1}
                                    max={10}
                                    __next40pxDefaultSize
                                    __nextHasNoMarginBottom
                                    disabled={('free' === options.plan || !isPro())}
                                    value={settings.fuse_weight_excerpt ?? 1}
                                    placeholder={1}
                                    onChange={(value) => {
                                        updateSetting('fuse_weight_excerpt', value);
                                    }}
                                />
                            </FlexItem>
                        </Flex>
                    </SettingsSection>
            </>
        }

        {searchType === 'algolia' &&
            <>

                <SettingsSection title={__('Algolia API', 'simply-static')} hint={__('Connect your Algolia account and search form.', 'simply-static')}
                    placement="algolia-api" requires={ (options.plan === 'free' || !isPro()) && 'both' }>
                        <TextControl
                            label={__('Application ID', 'simply-static')}
                            type={"password"}
                            __next40pxDefaultSize
                            __nextHasNoMarginBottom
                            help={__('Add your Algolia App ID.', 'simply-static')}
                            disabled={('free' === options.plan || !isPro())}
                            value={settings.algolia_app_id}
                            onChange={(app_id) => {
                                updateSetting('algolia_app_id', app_id);
                            }}
                        />

                        <TextControl
                            label={__('Admin API Key', 'simply-static')}
                            type={"password"}
                            __next40pxDefaultSize
                            __nextHasNoMarginBottom
                            help={__('Add your Algolia Admin API Key.', 'simply-static')}
                            disabled={('free' === options.plan || !isPro())}
                            value={settings.algolia_admin_api_key}
                            onChange={(api_key) => {
                                updateSetting('algolia_admin_api_key', api_key);
                            }}
                        />

                        <TextControl
                            label={__('Search-Only API Key', 'simply-static')}
                            type={"password"}
                            __next40pxDefaultSize
                            __nextHasNoMarginBottom
                            help={__('Add your Algolia Search-Only API Key here. This is the only key that will be visible on your static site.', 'simply-static')}
                            disabled={('free' === options.plan || !isPro())}
                            value={settings.algolia_search_api_key}
                            onChange={(api_key) => {
                                updateSetting('algolia_search_api_key', api_key);
                            }}
                        />

                        <TextControl
                            label={__('Name for your index', 'simply-static')}
                            type={"text"}
                            __next40pxDefaultSize
                            __nextHasNoMarginBottom
                            help={__('Add your Algolia index name here.', 'simply-static')}
                            disabled={('free' === options.plan || !isPro())}
                            value={settings.algolia_index}
                            onChange={(index) => {
                                updateSetting('algolia_index', index);
                            }}
                        />
                        <TextControl
                            label={__('CSS selector', 'simply-static')}
                            type={"text"}
                            __next40pxDefaultSize
                            __nextHasNoMarginBottom
                            help={__('Add the CSS selector for the <form> element that contains your search input field.', 'simply-static')}
                            disabled={('free' === options.plan || !isPro())}
                            value={settings.algolia_selector}
                            onChange={(selector) => {
                                updateSetting('algolia_selector', selector);
                            }}
                        />
                        <Notice status="warning" isDismissible={false}>
                            {__('If you have multiple search elements with different CSS selectors, separate them by a comma (,) such as: .search-form, .custom-search-form', 'simply-static')}
                        </Notice>
                    </SettingsSection>
            </>
        }

        <div className={"save-settings"}>
            {'pro' === options.plan && isPro() &&
                <SaveSettingsButton />
            }
        </div>
    </div>)
}

export default SearchSettings;
