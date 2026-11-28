import { extendBaseTheme } from '@chakra-ui/react';

// Static Studio's light theme, scoped to the embedded WordPress workspace.
export const workspaceTheme = extendBaseTheme( {
	config: {
		cssVarPrefix: 'ss-workspace',
		initialColorMode: 'light',
		useSystemColorMode: false,
	},
	fonts: {
		body: 'Inter, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif',
		heading:
			'Inter, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif',
	},
	colors: {
		brand: {
			50: '#eef2ff',
			100: '#e0e7ff',
			200: '#c7d2fe',
			300: '#a5b4fc',
			400: '#818cf8',
			500: '#5a20ff',
			600: '#4f1de6',
			700: '#4319cc',
			800: '#3815b3',
			900: '#2e1199',
		},
		gray: {
			50: '#f9fafb',
			100: '#f3f4f6',
			200: '#e5e7eb',
			300: '#d1d5db',
			400: '#9ca3af',
			500: '#6b7280',
			600: '#4b5563',
			700: '#374151',
			800: '#1e293b',
			900: '#0f172a',
		},
	},
	components: {
		Card: {
			baseStyle: {
				container: {
					bg: 'white',
					border: '1px solid',
					borderColor: 'gray.200',
					borderRadius: 'xl',
					boxShadow: 'none',
				},
				header: {
					px: 5,
					py: 4,
					fontSize: 'md',
					color: 'gray.900',
					borderBottom: '1px solid',
					borderColor: 'gray.100',
				},
				body: { px: 5, py: 4, minWidth: 0 },
			},
		},
	},
} );
