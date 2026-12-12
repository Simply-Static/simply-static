global.wp = { i18n: { __: text => text, sprintf: (text, value) => text.replace('%s', value) } };

jest.mock('@wordpress/components', () => ({
    Button: ({children, disabled, onClick}) => <button disabled={disabled} onClick={onClick}>{children}</button>,
    FormTokenField: ({label, value, onChange, disabled}) => <div className="components-form-token-field">
        <input aria-label={label} disabled={disabled} />
        {value.map(token => <button key={token} className="components-form-token-field__token" disabled={disabled}
            onClick={() => onChange(value.filter(item => item !== token))}>{token}</button>)}
    </div>,
    Flex: ({children}) => <div>{children}</div>,
    FlexItem: ({children}) => <div>{children}</div>,
    __experimentalSpacer: () => null,
    ToggleControl: () => null,
    RangeControl: ({label, disabled, value, min, max, step, onChange, help}) => <div>
        <input type="range" aria-label={label} disabled={disabled} value={value} min={min} max={max} step={step}
            onChange={event => onChange(event.target.valueAsNumber)} />
        <span>{help}</span>
    </div>,
    TextControl: () => null,
    Notice: () => null,
}));
jest.mock('@wordpress/api-fetch', () => ({ __esModule: true, default: jest.fn() }));

const { act, fireEvent, render, screen, within } = require('@testing-library/react');
const apiFetch = require('@wordpress/api-fetch').default;
const SettingsContextProvider = require('../context/SettingsContext').default;
const GeneralSettings = require('./GeneralSettings').default;

const settings = {
    smart_crawl: true,
    crawlers: ['plugin_assets', 'theme_assets'],
    plugins_to_include: ['security', 'simply-static-pro'],
    themes_to_include: ['child'],
    destination_scheme: 'https://',
    destination_host: 'static.example',
};

const catalogs = {
    crawlers: { data: [
        { id: 'plugin_assets', name: 'Plugin Assets', active: true, can_run: true },
        { id: 'theme_assets', name: 'Theme Assets', active: true, can_run: true },
    ] },
    'active-plugins': { data: [
        { slug: 'security', label: 'Security Plugin' },
        { slug: 'analytics', label: 'Analytics' },
        { slug: 'simply-static-pro', label: 'Simply Static Pro', required: true },
    ] },
    'active-themes': { data: [{ slug: 'child', label: 'Child Theme' }, { slug: 'parent', label: 'Parent Theme' }] },
    'post-types': { data: [] },
    pages: [],
};

function renderGeneral() {
    return render(<SettingsContextProvider><GeneralSettings /></SettingsContextProvider>);
}

beforeEach(() => {
    global.options = {
        plan: 'pro', connect: { is_connected: true }, can_generate: false,
        current_settings: settings, home: 'https://wordpress.example',
    };
    apiFetch.mockReset().mockImplementation(({path, method}) => {
        if (method === 'POST') return Promise.resolve({ status: 200 });
        return Promise.resolve(catalogs[path.split('/').pop()]);
    });
});

it('defaults to serial fetching and saves a numeric request limit on Free', async () => {
    options.plan = 'free';
    options.current_settings = { ...settings, smart_crawl: false };
    options.fetch_pool = { unavailable: '', filtered: false };
    const page = renderGeneral();
    const field = await screen.findByLabelText('Concurrent Requests');
    expect(field.closest('details')).toBe(screen.getByText('Crawling').closest('details'));
    expect(screen.queryByText('Performance')).toBeNull();
    expect(field.value).toBe('1');
    expect(field.disabled).toBe(false);
    expect([field.type, field.min, field.max, field.step]).toEqual(['range', '1', '4', '1']);
    expect(screen.getByText('1 — Standard (default)')).toBeTruthy();
    fireEvent.change(field, { target: { value: '2' } });
    expect(screen.getByText('2 — Balanced')).toBeTruthy();
    fireEvent.click(screen.getByRole('button', { name: 'Save Settings' }));
    await screen.findByText('Settings saved successfully.');
    const saved = apiFetch.mock.calls.map(([request]) => request).find(request => request.method === 'POST').data;
    expect(saved.fetch_concurrency).toBe(2);
    page.unmount();
    options.current_settings = saved;
    renderGeneral();
    expect((await screen.findByLabelText('Concurrent Requests')).value).toBe('2');
});

it('shows only the tip for the selected request limit', async () => {
    renderGeneral();
    const field = await screen.findByLabelText('Concurrent Requests');
    const tips = [/Best for shared hosting/, /spare capacity/, /stays responsive/, /most load on your server/];
    for (const [index, tip] of tips.entries()) {
        fireEvent.change(field, { target: { value: String(index + 1) } });
        expect(screen.getByText(tip)).toBeTruthy();
        for (const other of tips.filter(item => item !== tip)) {
            expect(screen.queryByText(other)).toBeNull();
        }
    }
});

it('explains serial fallback without overwriting the saved limit', async () => {
    options.current_settings = { ...settings, fetch_concurrency: 3 };
    options.fetch_pool = { unavailable: 'Missing cURL multi.' };
    renderGeneral();
    const field = await screen.findByLabelText('Concurrent Requests');
    expect(field.disabled).toBe(true);
    expect(field.value).toBe('3');
    expect(screen.queryByText(/stays responsive/)).toBeNull();
    expect(screen.getByText(/Missing cURL multi.*one page at a time/)).toBeTruthy();
});

it('saves a required-only plugin selection and restores it on reopening General', async () => {
    const page = renderGeneral();
    const field = (await screen.findByLabelText('Plugins to Include')).closest('.components-form-token-field');
    expect(within(field).queryByText('Analytics')).toBeNull();
    expect(within(field).queryByText('Simply Static Pro')).toBeNull();
    fireEvent.click(within(field).getByText('Security Plugin'));
    fireEvent.click(screen.getByRole('button', { name: 'Save Settings' }));
    await screen.findByText('Settings saved successfully.');
    const saved = apiFetch.mock.calls.map(([request]) => request).find(request => request.method === 'POST').data;
    expect(saved.plugins_to_include).toEqual(['simply-static-pro']);
    expect(saved.themes_to_include).toEqual(['child']);
    page.unmount();
    options.current_settings = saved;
    renderGeneral();
    const restored = (await screen.findByLabelText('Plugins to Include')).closest('.components-form-token-field');
    expect(restored.querySelectorAll('.components-form-token-field__token')).toHaveLength(0);
});

it('uses the saved selection when the plugin catalog arrives before the settings', async () => {
    delete options.current_settings;
    let loadSettings;
    const pending = new Promise(resolve => { loadSettings = resolve; });
    apiFetch.mockImplementation(({path}) => path.endsWith('/settings') ? pending : Promise.resolve(catalogs[path.split('/').pop()]));
    renderGeneral();
    await act(async () => { loadSettings(settings); });
    const field = (await screen.findByLabelText('Plugins to Include')).closest('.components-form-token-field');
    expect(within(field).getByText('Security Plugin')).toBeTruthy();
    expect(within(field).queryByText('Analytics')).toBeNull();
});

it.each([['free', true], ['pro', false]])('keeps the plugin selection read-only for plan %s with connection %s', async (plan, connected) => {
    options.plan = plan;
    options.connect = { is_connected: connected };
    renderGeneral();
    expect((await screen.findByLabelText('Plugins to Include')).disabled).toBe(true);
});
