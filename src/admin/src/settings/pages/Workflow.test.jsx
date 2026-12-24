global.wp = { i18n: { __: text => text, sprintf: (text, value) => text.replace('%s', value) } };
global.options = { plan: 'pro' };

jest.mock('@wordpress/api-fetch', () => ({ __esModule: true, default: ({path}) =>
    Promise.resolve(path.endsWith('/pages') ? [{ label: 'News', value: 71 }] : []) }));
jest.mock('@wordpress/components', () => ({
    FormTokenField: () => null,
    TextControl: () => null,
    __experimentalSpacer: () => null,
    ToggleControl: ({label, checked, onChange, disabled}) => <input type="checkbox" aria-label={label}
        checked={checked} disabled={disabled} onChange={event => onChange(event.target.checked)} />,
}));
jest.mock('../components/SaveSettingsButton', () => () => null);

const { act, fireEvent, render, screen } = require('@testing-library/react');
const { SettingsContext } = require('../context/SettingsContext');
const Workflow = require('./Workflow').default;

it('keeps Changes Only settings editable when Single Push is disabled', async () => {
    const updateSetting = jest.fn();
    const settings = { ss_use_single_exports: false, ss_single_include_archives: false };
    await act(async () => {
        render(<SettingsContext.Provider value={{ settings, updateSetting, isPro: () => true }}>
            <Workflow />
        </SettingsContext.Provider>);
    });

    expect(screen.queryByLabelText('Use Auto Push?')).toBeNull();
    const pages = screen.getByRole('combobox', { name: 'Pages to update' });
    expect(pages.disabled).toBe(false);
    fireEvent.change(pages, { target: { value: 'News' } });
    fireEvent.click(screen.getByRole('option', { name: 'News' }));
    expect(updateSetting).toHaveBeenCalledWith('ss_single_pages', [71]);

    const archives = screen.getByLabelText('Update archives (author/date/post_type)');
    expect(archives.checked).toBe(false);
    fireEvent.click(archives);
    expect(updateSetting).toHaveBeenCalledWith('ss_single_include_archives', true);
});
