import SettingsContextProvider from './context/SettingsContext';
import SettingsPage from './components/SettingsPage';
import { ThemeProvider } from '@chakra-ui/react';
import { workspaceTheme } from './workspaceTheme';
import './settings.scss';

function Settings() {
	return (
		<SettingsContextProvider>
			<ThemeProvider
				theme={ workspaceTheme }
				cssVarsRoot="#simplystatic-settings"
			>
				<SettingsPage />
			</ThemeProvider>
		</SettingsContextProvider>
	);
}
export default Settings;
