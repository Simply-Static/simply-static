global.wp = {
	i18n: {
		__: ( value ) => value,
	},
};

global.options = {
	blog_id: 1,
	can_view_diagnostics: false,
};

jest.mock( '@wordpress/api-fetch', () => ( {
	__esModule: true,
	default: jest.fn(),
} ) );

jest.mock( '../../hooks/useInterval', () => ( {
	__esModule: true,
	default: jest.fn(),
} ) );

const { act, render, waitFor } = require( '@testing-library/react' );
const { useContext } = require( '@wordpress/element' );
const apiFetch = require( '@wordpress/api-fetch' ).default;
const useInterval = require( '../../hooks/useInterval' ).default;
const SettingsContextProvider = require( './SettingsContext' ).default;
const {
	SettingsContext,
	parseActionResponse,
} = require( './SettingsContext' );

describe( 'parseActionResponse', () => {
	it( 'accepts successful encoded responses', () => {
		expect( parseActionResponse( '{"status":200,"message":"Ok"}' ) ).toEqual( {
			status: 200,
			message: 'Ok',
		} );
	} );

	it( 'rejects application errors returned with HTTP 200', () => {
		expect( () =>
			parseActionResponse( '{"status":409,"message":"Export active"}' )
		).toThrow( 'Export active' );
	} );

	it( 'rejects invalid encoded responses', () => {
		expect( () => parseActionResponse( 'not-json' ) ).toThrow(
			'The server returned an invalid response.'
		);
	} );
} );

describe( 'SettingsContext actions and polling', () => {
	let currentContext;

	function CaptureContext() {
		currentContext = useContext( SettingsContext );
		return null;
	}

	beforeEach( () => {
		currentContext = null;
		apiFetch.mockReset();
		useInterval.mockClear();
		apiFetch.mockImplementation( ( request ) => {
			if ( request.path === '/simplystatic/v1/settings' && ! request.method ) {
				return Promise.resolve( { delivery_method: 'local' } );
			}
			if ( request.path === '/simplystatic/v1/is-running' ) {
				return Promise.resolve(
					JSON.stringify( { running: false, paused: false } )
				);
			}
			return Promise.resolve( JSON.stringify( { status: 200 } ) );
		} );
	} );

	async function renderProvider() {
		render(
			<SettingsContextProvider>
				<CaptureContext />
			</SettingsContextProvider>
		);
		await waitFor( () => expect( currentContext ).not.toBeNull() );
		await waitFor( () =>
			expect( apiFetch ).toHaveBeenCalledWith( {
				path: '/simplystatic/v1/settings',
			} )
		);
	}

	function latestStatusPoll() {
		return useInterval.mock.calls.filter( ( [ , delay ] ) => delay === 5000 ).pop()[ 0 ];
	}

	it( 'requires a successful application response before confirming a save', async () => {
		await renderProvider();
		apiFetch.mockResolvedValueOnce( '{"status":409,"message":"Export active"}' );
		await expect( currentContext.saveSettings() ).rejects.toThrow( 'Export active' );
		apiFetch.mockResolvedValueOnce( '{}' );
		await expect( currentContext.saveSettings() ).rejects.toThrow( 'Could not save settings.' );
		apiFetch.mockResolvedValueOnce( '{"status":200,"message":"Ok"}' );
		await act( async () => {
			await expect( currentContext.saveSettings() ).resolves.toMatchObject( { shouldReload: false } );
		} );
	} );

	it( 'keeps one status request pending across interval ticks and renders', async () => {
		await renderProvider();
		await act( async () => currentContext.setIsRunning( true ) );

		let finishPoll;
		apiFetch.mockImplementationOnce( () => new Promise( ( resolve ) => {
			finishPoll = resolve;
		} ) );

		let pendingPoll;
		await act( async () => {
			pendingPoll = latestStatusPoll()();
			await latestStatusPoll()();
			currentContext.setIsPaused( true );
		} );
		await act( async () => latestStatusPoll()() );
		expect( apiFetch.mock.calls.filter( ( [ request ] ) => request.path === '/simplystatic/v1/is-running' ) ).toHaveLength( 2 );

		await act( async () => {
			finishPoll( JSON.stringify( { running: true, paused: false } ) );
			await pendingPoll;
		} );
		expect( currentContext.isRunning ).toBe( true );
		expect( currentContext.isPaused ).toBe( false );

		await act( async () => latestStatusPoll()() );
		expect( apiFetch.mock.calls.filter( ( [ request ] ) => request.path === '/simplystatic/v1/is-running' ) ).toHaveLength( 3 );
	} );

	it.each( [
		[ 'transport error', () => Promise.reject( new Error( 'Gateway timeout' ) ) ],
		[ 'invalid JSON', () => Promise.resolve( 'Bad Gateway' ) ],
		[ 'server error', () => Promise.resolve( JSON.stringify( { status: 500, message: 'Unavailable' } ) ) ],
	] )( 'retries polling after a %s while preserving the last state', async ( label, response ) => {
		await renderProvider();
		await act( async () => currentContext.setIsRunning( true ) );
		apiFetch.mockImplementationOnce( response );

		await act( async () => latestStatusPoll()() );
		expect( currentContext.isRunning ).toBe( true );
		expect( currentContext.isPaused ).toBe( false );

		await act( async () => latestStatusPoll()() );
		expect( currentContext.isRunning ).toBe( false );
		expect( apiFetch.mock.calls.filter( ( [ request ] ) => request.path === '/simplystatic/v1/is-running' ) ).toHaveLength( 3 );
	} );

    it('keeps a push starting through stale idle results and submits once on a double click', async () => {
        await renderProvider();
        let resolveStart, resolveIdle;
        const idle = { running: false, paused: false, last_export_result: 'done' };
        apiFetch.mockImplementationOnce(() => new Promise(resolve => { resolveIdle = resolve; }))
            .mockImplementationOnce(() => new Promise(resolve => { resolveStart = resolve; }));
        let stale, request;
        act(() => {
            stale = currentContext.checkIfRunning();
            request = currentContext.startPush({ blog_id: 1, type: 'export' });
            currentContext.startPush({ blog_id: 1, type: 'export' });
        });
        expect(currentContext.isStarting).toBe(true);
        expect(currentContext.isRunning).toBe(false);
        expect(apiFetch.mock.calls.filter(([r]) => r.path.endsWith('/start-export'))).toHaveLength(1);
        await act(async () => { resolveIdle(idle); await stale; });
        expect(currentContext.isStarting).toBe(true);
        apiFetch.mockResolvedValueOnce(idle);
        await act(async () => currentContext.checkIfRunning());
        expect(currentContext.isStarting).toBe(true);
        apiFetch.mockResolvedValueOnce({ running: true, paused: false, progress: 7 });
        await act(async () => { resolveStart({status: 200}); await request; });
        expect(currentContext.isStarting).toBe(false);
        expect(currentContext.isRunning).toBe(true);
        expect(currentContext.lastPush.progress).toBe(7);
    });

    it('releases a rejected start and reconciles an inline completion on retry', async () => {
        await renderProvider();
        const failure = {status: 409, message: 'Already active'};
        apiFetch.mockResolvedValueOnce(JSON.stringify(failure));
        await act(async () => {
            await expect(currentContext.startPush({})).rejects.toEqual(failure);
        });
        expect(currentContext.isStarting).toBe(false);
        apiFetch.mockResolvedValueOnce({status: 200})
            .mockResolvedValueOnce({running: false, paused: false, last_export_result: 'done', last_export_end: 'new end'});
        await act(async () => currentContext.startPush({}));
        expect(currentContext.isStarting).toBe(false);
        expect(currentContext.lastExportEnd).toBe('new end');
    });

	it( 'marks portable imports and refreshes the server-sanitized settings', async () => {
		await renderProvider();

		await act( async () => {
			await currentContext.importSettings( { delivery_method: 'zip' } );
		} );

		expect( apiFetch ).toHaveBeenCalledWith( {
			path: '/simplystatic/v1/settings',
			method: 'POST',
			data: {
				delivery_method: 'zip',
				__simply_static_import: true,
			},
		} );
		expect( currentContext.settings ).toEqual( { delivery_method: 'local' } );
	} );

	it( 'does not overwrite migrated settings with a stale client snapshot', async () => {
		await renderProvider();

		await act( async () => {
			await currentContext.migrateSettings();
		} );

		expect( apiFetch ).toHaveBeenCalledWith( {
			path: '/simplystatic/v1/migrate',
			method: 'POST',
			data: { migrate: true },
		} );
		expect(
			apiFetch.mock.calls.filter(
				( [ request ] ) =>
					request.path === '/simplystatic/v1/settings' &&
					request.method === 'POST'
			)
		).toHaveLength( 0 );
	} );

	it( 'rejects encoded maintenance conflicts instead of reporting success', async () => {
		await renderProvider();
		apiFetch.mockImplementationOnce( () =>
			Promise.resolve(
				JSON.stringify( { status: 409, message: 'Worker active' } )
			)
		);

		await expect( currentContext.resetDatabase() ).rejects.toThrow(
			'Worker active'
		);
	} );
} );
