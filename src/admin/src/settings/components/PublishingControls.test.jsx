global.wp = {
	i18n: {
		__: ( value ) => value,
		_n: ( singular, plural, number ) =>
			1 === number ? singular : plural,
		sprintf: ( value, ...args ) => {
			let nextArg = 0;
			return value.replace( /%(?:(\d+)\$)?[ds]/g, ( match, position ) => {
				const index = position ? Number( position ) - 1 : nextArg++;
				return args[ index ];
			} );
		},
	},
};

global.options = {
	allowed_pages: [],
	builds: {},
	can_export_languages: false,
	integrations: { multilingual: { can_run: false } },
	is_multisite: false,
	is_network: false,
	languages: [],
	logo: '',
	plan: 'free',
	selectable_sites: [],
	uam_enabled: false,
};

jest.mock( '@wordpress/api-fetch', () => ( {
	__esModule: true,
	default: jest.fn(),
} ) );

jest.mock( '../../hooks/useInterval', () => ( {
	__esModule: true,
	default: jest.fn(),
} ) );

jest.mock( '@wordpress/components', () => {
	const React = require( '@wordpress/element' );
	const wrap = ( tag ) => ( { children, ...props } ) =>
		React.createElement( tag, props, children );

	return {
		__experimentalNavigatorButton: wrap( 'button' ),
		__experimentalSpacer: wrap( 'div' ),
		Animate: ( { children } ) =>
			'string' === typeof children ? children : children( {} ),
		Button: ( { children, href, target, onClick, disabled, className, 'aria-label': ariaLabel } ) =>
			href
				? React.createElement( 'a', { href, target, className }, children )
				: React.createElement(
						'button',
						{ type: 'button', onClick, disabled, className, 'aria-label': ariaLabel },
						children
				  ),
		Card: wrap( 'div' ),
		CardBody: wrap( 'div' ),
		Dashicon: ( { icon } ) =>
			React.createElement( 'span', { 'data-icon': icon } ),
		Modal: ( { children, title, onRequestClose, className } ) =>
			React.createElement(
				'div',
				{ role: 'dialog', 'aria-label': title, className },
				React.createElement( 'button', { type: 'button', onClick: onRequestClose }, 'Close' ),
				children
			),
		Notice: ( { children, className } ) =>
			React.createElement( 'div', { role: 'alert', className }, children ),
		SelectControl: ( {
			children,
			value,
			disabled,
			onChange,
			className,
			options: controlOptions = [],
		} ) =>
			React.createElement(
				'select',
				{
					value,
					disabled,
					className,
					onChange: ( event ) => onChange( event.target.value ),
				},
				children ||
					controlOptions.map( ( option ) =>
						React.createElement(
							'option',
							{ key: option.value, value: option.value },
							option.label
						)
					)
			),
		Tooltip: wrap( 'div' ),
		Spinner: () => React.createElement( 'span', null, 'Loading' ),
	};
} );

jest.mock( './GenerateButtons', () => {
	const React = require( '@wordpress/element' );

	return {
		__esModule: true,
		default: ( { startExport, cancelExport, pauseExport, resumeExport } ) =>
			React.createElement(
				'div',
				null,
				React.createElement(
					'button',
					{ type: 'button', onClick: startExport },
					'Generate'
				),
				React.createElement(
					'button',
					{ type: 'button', onClick: cancelExport },
					'Cancel'
				),
				React.createElement(
					'button',
					{ type: 'button', onClick: pauseExport },
					'Pause'
				),
				React.createElement(
					'button',
					{ type: 'button', onClick: resumeExport },
					'Resume'
				)
			),
	};
} );

const { act, fireEvent, render, screen, waitFor } = require( '@testing-library/react' );
const apiFetch = require( '@wordpress/api-fetch' ).default;
const { SettingsContext } = require( '../context/SettingsContext' );
const PublishingControls = require( './PublishingControls' ).default;

const usePendingChanges = require( '../../hooks/usePendingChanges' ).default;
const NotificationCenter = require( './NotificationCenter' ).default;
const PendingChangesModal = require( './PendingChangesModal' ).default;

function HeaderActions( { context } ) {
    const { useState, useRef } = require( '@wordpress/element' );
    const [ open, setOpen ] = useState( false );
    const trigger = useRef( null );
    const [ reviewing, setReviewing ] = useState( false );
    const changes = usePendingChanges( true, context.isRunning );
    return <>
        <NotificationCenter open={ open } setOpen={ setOpen } trigger={ trigger } changes={ changes } canReview={ options.plan === 'pro' && context.isPro() }
            onReview={ () => { setOpen( false ); setReviewing( true ); } } />
        { reviewing && <PendingChangesModal actionsDisabled={ context.isRunning || context.isPaused || context.isRollbackRunning }
            onCleared={ changes.onCleared } onRequestClose={ () => setReviewing( false ) } /> }
        <PublishingControls changes={ changes } />
    </>;
}
async function openNotifications() {
    fireEvent.click( await screen.findByRole( 'button', { name: /^Notifications/ } ) );
}

const actions = [
	{
		label: 'Cancel',
		path: '/simplystatic/v1/cancel-export',
		expected: {
			setIsResumed: false,
			setIsPaused: false,
			setIsRunning: false,
		},
	},
	{
		label: 'Pause',
		path: '/simplystatic/v1/pause-export',
		expected: {
			setIsRunning: false,
			setIsResumed: false,
			setIsPaused: true,
		},
	},
	{
		label: 'Resume',
		path: '/simplystatic/v1/resume-export',
		expected: {
			setIsResumed: true,
			setIsPaused: false,
			setIsRunning: true,
		},
	},
];

let actionResponse;

function renderPublishingControls( contextOverrides = {} ) {
	const setters = {
		setIsPaused: jest.fn(),
		setIsResumed: jest.fn(),
		setIsRunning: jest.fn(),
	};
	const context = {
		blogId: 17,
		canRunIntegration: () => false,
		getSettings: jest.fn(),
		isDelayed: 0,
		isPaused: false,
		isPro: () => false,
		isResumed: false,
		isRollbackRunning: false,
		isRunning: true,
		settings: {},
		setShowMobileNav: jest.fn(),
		setSnapshotRollback: jest.fn(),
		showMobileNav: false,
		snapshotRollback: { running: false },
		updateFromNetwork: jest.fn(),
		...setters,
		...contextOverrides,
	};

	const rendered = render(
		<SettingsContext.Provider value={ context }>
			<HeaderActions context={ context } />
		</SettingsContext.Provider>
	);

	return { ...rendered, context, setters };
}

describe( 'PublishingControls actions', () => {
	beforeEach( () => {
		options.plan = 'free';
		options.is_multisite = false;
		options.selectable_sites = [];
		actionResponse = JSON.stringify( { status: 200 } );
		apiFetch.mockReset();
		apiFetch.mockImplementation( ( { path } ) => {
			if ( '/simplystatic/v1/unpushed-changes' === path ) {
				return Promise.resolve(
					JSON.stringify( { status: 200, data: { total: 0 } } )
				);
			}
			if ( '/simplystatic/v1/check-can-run' === path ) {
				return Promise.resolve( JSON.stringify( { can_run: true } ) );
			}

			return Promise.resolve( actionResponse );
		} );
		global.alert = jest.fn();
	} );

	it.each(
		actions.flatMap( ( action ) =>
			[ 409, 500 ].map( ( status ) => ( { ...action, status } ) )
		)
	)(
		'does not mutate state when $label returns encoded status $status',
		async ( action ) => {
			const { status } = action;
			const message = `<img src=x onerror="alert(1)">${ action.label } failed`;
			actionResponse = JSON.stringify( { status, message } );
			const { container, setters } = renderPublishingControls();

			fireEvent.click( screen.getByRole( 'button', { name: action.label } ) );

			await waitFor( () =>
				expect( global.alert ).toHaveBeenCalledWith( message )
			);
			expect( container.querySelector( '[onerror]' ) ).toBeNull();
			expect( apiFetch ).toHaveBeenCalledWith( {
				path: action.path,
				method: 'POST',
				data: { blog_id: 17 },
			} );
			Object.values( setters ).forEach( ( setter ) =>
				expect( setter ).not.toHaveBeenCalled()
			);
		}
	);

	it.each( actions )(
		'updates state only after an explicit success for $label',
		async ( action ) => {
			actionResponse = JSON.stringify( { status: '200' } );
			const { setters } = renderPublishingControls();

			fireEvent.click( screen.getByRole( 'button', { name: action.label } ) );

			await waitFor( () => {
				Object.entries( action.expected ).forEach( ( [ setter, value ] ) =>
					expect( setters[ setter ] ).toHaveBeenCalledWith( value )
				);
			} );
			expect( global.alert ).not.toHaveBeenCalled();
		}
	);

    it( 'starts the selected push for the current site', async () => {
        const startPush = jest.fn().mockResolvedValue();
        renderPublishingControls( { isRunning: false, startPush } );
        await act( async () => fireEvent.click( screen.getByRole( 'button', { name: 'Generate' } ) ) );
        expect( startPush ).toHaveBeenCalledWith( { blog_id: 17, type: 'export', language: '' } );
    } );

	it.each( [ 409, 500, 503 ] )( 'keeps a rejected push visible after the alert for status %s', async ( status ) => {
		const message = 'A platform backup is active. Wait for it to finish before starting an export.';
		const startPush = jest.fn().mockRejectedValue( { status, message } );
		const { setters, context } = renderPublishingControls( { isRunning: false, startPush } );

		fireEvent.click( screen.getByRole( 'button', { name: 'Generate' } ) );

		await screen.findByText( message );
		expect( screen.getByRole( 'alert' ).textContent ).toContain( message );
		expect( global.alert ).toHaveBeenCalledWith( message );
		expect( setters.setIsRunning ).not.toHaveBeenCalled();
		expect( context.setSnapshotRollback ).not.toHaveBeenCalled();
	} );

	it( 'keeps HTTP push failures visible without exposing HTML', async () => {
		const message = '<img src=x onerror="alert(1)">Backup active';
		const startPush = jest.fn().mockRejectedValue( { message, data: { status: 409 } } );
		const { container, setters } = renderPublishingControls( { isRunning: false, startPush } );

		fireEvent.click( screen.getByRole( 'button', { name: 'Generate' } ) );

		await screen.findByText( message );
		expect( container.querySelector( '[onerror]' ) ).toBeNull();
		expect( setters.setIsRunning ).not.toHaveBeenCalled();
	} );

	it( 'auto-selects Changes Only after a successful export with unpushed changes', async () => {
		options.plan = 'pro';
		apiFetch.mockImplementation( ( { path } ) => {
			if ( '/simplystatic/v1/unpushed-changes' === path ) {
				return Promise.resolve( JSON.stringify( {
					status: 200,
					data: { total: 3, last_export_failed: false },
				} ) );
			}

			return Promise.resolve( actionResponse );
		} );
		renderPublishingControls( { isRunning: false, isPro: () => true } );

		await waitFor( () =>
			expect( screen.getByRole( 'combobox' ).value ).toBe( 'update' )
		);
	} );

	it( 'opens the pending changes review when detailed results are available', async () => {
		options.plan = 'pro';
		apiFetch.mockImplementation( ( { path } ) => {
			if ( '/simplystatic/v1/unpushed-changes' === path ) {
				return Promise.resolve( JSON.stringify( {
					status: 200,
					data: { total: 3, details_available: true },
				} ) );
			}
			if ( path.startsWith( '/simplystatic/v1/pending-changes?' ) ) {
				return Promise.resolve( {
					items: [],
					total: 0,
					total_pages: 1,
					page: 1,
					review_token: 'review-1',
					can_clear: true,
					full_export_required: false,
					full_export_reasons: [],
				} );
			}

			return Promise.resolve( actionResponse );
		} );
		renderPublishingControls( { isRunning: false, isPro: () => true } );

		await openNotifications();
		fireEvent.click( await screen.findByRole( 'button', { name: 'Review 3 unpushed changes' } ) );

		await screen.findByRole( 'dialog', { name: 'Pending changes' } );
		expect( apiFetch ).toHaveBeenCalledWith( {
			path: '/simplystatic/v1/pending-changes?page=1&per_page=20',
			method: 'GET',
		} );
	} );

	it( 'keeps the legacy unpushed count non-interactive without the details flag', async () => {
		options.plan = 'pro';
		apiFetch.mockImplementation( ( { path } ) => path === '/simplystatic/v1/unpushed-changes'
			? Promise.resolve( JSON.stringify( { status: 200, data: { total: 3 } } ) )
			: Promise.resolve( actionResponse ) );
		renderPublishingControls( { isRunning: false, isPro: () => true } );

		await openNotifications();
		await screen.findByText( '3 unpushed changes' );
		expect( screen.queryByRole( 'button', { name: 'Review 3 unpushed changes' } ) ).toBeNull();
	} );

	it( 'refreshes the notification summary after the modal clears a review', async () => {
		options.plan = 'pro';
		let summaryRequests = 0;
		apiFetch.mockImplementation( ( { path, method } ) => {
			if ( '/simplystatic/v1/unpushed-changes' === path ) {
				summaryRequests += 1;
				return Promise.resolve( JSON.stringify( {
					status: 200,
					data: { total: 1 === summaryRequests ? 1 : 0, details_available: true },
				} ) );
			}
			if ( 'POST' === method && '/simplystatic/v1/pending-changes/clear' === path ) {
				return Promise.resolve( { cleared: true, total: 0, summary: { changes_count: 0 } } );
			}
			if ( path.startsWith( '/simplystatic/v1/pending-changes?' ) ) {
				return Promise.resolve( {
					items: [ { id: 1, title: 'Home', url: 'https://example.com/', type: 'content', modified_gmt: '2026-11-18 10:00:00' } ],
					total: 1,
					total_pages: 1,
					page: 1,
					review_token: 'review-1',
					can_clear: true,
					full_export_required: false,
					full_export_reasons: [],
				} );
			}

			return Promise.resolve( actionResponse );
		} );
		renderPublishingControls( { isRunning: false, isPro: () => true } );

		await openNotifications();
		fireEvent.click( await screen.findByRole( 'button', { name: 'Review 1 unpushed change' } ) );
		fireEvent.click( await screen.findByRole( 'button', { name: 'Clear tracked changes' } ) );
		fireEvent.click( screen.getByRole( 'button', { name: 'Confirm clear' } ) );

		await waitFor( () => expect( summaryRequests ).toBe( 2 ) );
		expect( screen.getByRole( 'button', { name: 'Notifications' } ) ).toBeTruthy();
		expect( screen.getByRole( 'combobox' ).value ).toBe( 'export' );
	} );

	it( 'keeps a manually selected Changes Only type after clearing the last change', async () => {
		options.plan = 'pro';
		let summaryRequests = 0;
		apiFetch.mockImplementation( ( { path, method } ) => {
			if ( '/simplystatic/v1/unpushed-changes' === path ) {
				summaryRequests += 1;
				return Promise.resolve( JSON.stringify( {
					status: 200,
					data: { total: 1 === summaryRequests ? 1 : 0, details_available: true },
				} ) );
			}
			if ( 'POST' === method && '/simplystatic/v1/pending-changes/clear' === path ) {
				return Promise.resolve( { cleared: true, total: 0, summary: { changes_count: 0 } } );
			}
			if ( path.startsWith( '/simplystatic/v1/pending-changes?' ) ) {
				return Promise.resolve( {
					items: [ { id: 1, title: 'Home', url: 'https://example.com/', type: 'content', modified_gmt: '2026-11-18 10:00:00' } ],
					total: 1,
					total_pages: 1,
					page: 1,
					review_token: 'review-1',
					can_clear: true,
					full_export_required: false,
					full_export_reasons: [],
				} );
			}

			return Promise.resolve( actionResponse );
		} );
		renderPublishingControls( { isRunning: false, isPro: () => true } );

		const exportType = screen.getByRole( 'combobox' );
		await waitFor( () => expect( exportType.value ).toBe( 'update' ) );
		fireEvent.change( exportType, { target: { value: 'export' } } );
		fireEvent.change( exportType, { target: { value: 'update' } } );
		await openNotifications();
		fireEvent.click( screen.getByRole( 'button', { name: 'Review 1 unpushed change' } ) );
		fireEvent.click( await screen.findByRole( 'button', { name: 'Clear tracked changes' } ) );
		fireEvent.click( screen.getByRole( 'button', { name: 'Confirm clear' } ) );

		await screen.findByText( 'The tracked Changes Only list was cleared.' );
		expect( exportType.value ).toBe( 'update' );
	} );

	it( 'keeps clear success visible when the notification count refresh fails', async () => {
		options.plan = 'pro';
		let summaryRequests = 0;
		apiFetch.mockImplementation( ( { path, method } ) => {
			if ( '/simplystatic/v1/unpushed-changes' === path ) {
				summaryRequests += 1;
				return 1 === summaryRequests
					? Promise.resolve( JSON.stringify( { status: 200, data: { total: 1, details_available: true } } ) )
					: Promise.reject( new Error( 'Summary refresh failed' ) );
			}
			if ( 'POST' === method && '/simplystatic/v1/pending-changes/clear' === path ) {
				return Promise.resolve( { cleared: true, total: 0, summary: { changes_count: 0 } } );
			}
			if ( path.startsWith( '/simplystatic/v1/pending-changes?' ) ) {
				return Promise.resolve( {
					items: [ { id: 1, title: 'Home', url: 'https://example.com/', type: 'content', modified_gmt: '2026-11-18 10:00:00' } ],
					total: 1,
					total_pages: 1,
					page: 1,
					review_token: 'review-1',
					can_clear: true,
					full_export_required: false,
					full_export_reasons: [],
				} );
			}

			return Promise.resolve( actionResponse );
		} );
		renderPublishingControls( { isRunning: false, isPro: () => true } );

		await openNotifications();
		fireEvent.click( await screen.findByRole( 'button', { name: 'Review 1 unpushed change' } ) );
		fireEvent.click( await screen.findByRole( 'button', { name: 'Clear tracked changes' } ) );
		fireEvent.click( screen.getByRole( 'button', { name: 'Confirm clear' } ) );

		expect( await screen.findByText( 'The tracked Changes Only list was cleared.' ) ).not.toBeNull();
		fireEvent.click( screen.getByRole( 'button', { name: 'Close' } ) );
		await openNotifications();
		expect( await screen.findByText( /Changes could not be checked/ ) ).not.toBeNull();
	} );

	it( 'requires Full Site for site-wide changes even with pending content', async () => {
		options.plan = 'pro';
		apiFetch.mockImplementation( ( { path } ) => path === '/simplystatic/v1/unpushed-changes'
			? Promise.resolve( JSON.stringify( { status: 200, data: { total: 3, full_export_required: true } } ) )
			: Promise.resolve( actionResponse ) );
		renderPublishingControls( { isRunning: false, isPro: () => true } );
		expect( screen.queryByText( /A site-wide change/ ) ).toBeNull();
		await openNotifications();
		await screen.findByText( /A site-wide change requires a Full Site export/ );
		expect( screen.getByRole( 'combobox' ).value ).toBe( 'export' );
		expect( document.querySelector( 'option[value="update"]' ).disabled ).toBe( true );
	} );

	it( 'keeps a site-wide requirement reviewable when there are no pending content items', async () => {
		options.plan = 'pro';
		apiFetch.mockResolvedValue( { status: 200, data: { total: 0, full_export_required: true, details_available: true } } );
		renderPublishingControls( { isRunning: false, isPro: () => true } );
		const bell = await screen.findByRole( 'button', { name: 'Notifications, Full Site push required' } );
		expect( screen.queryByRole( 'region', { name: 'Notifications' } ) ).toBeNull();
		fireEvent.click( bell );
		expect( screen.getByRole( 'button', { name: 'Review Full Site requirement' } ) ).toBeTruthy();
		fireEvent.keyDown( document, { key: 'Escape' } );
		expect( screen.queryByRole( 'region', { name: 'Notifications' } ) ).toBeNull();
		expect( document.activeElement ).toBe( bell );
	} );

	it( 'shows the reported change categories and the latest count after a refresh', async () => {
		apiFetch.mockResolvedValueOnce( { status: 200, data: { total: 4, modified_count: 3, media_count: 1 } } )
			.mockResolvedValue( { status: 200, data: { total: 0 } } );
		renderPublishingControls( { isRunning: false } );
		fireEvent.click( await screen.findByRole( 'button', { name: 'Notifications, 4 unpushed changes' } ) );
		expect( screen.getByText( 'Content' ).nextElementSibling.textContent ).toBe( '3' );
		expect( screen.getByText( 'Media' ).nextElementSibling.textContent ).toBe( '1' );
		fireEvent.click( screen.getByRole( 'button', { name: 'Refresh notifications' } ) );
		await screen.findByText( 'No pending changes' );
		expect( screen.getByRole( 'button', { name: 'Notifications' } ) ).toBeTruthy();
	} );

	it( 'shows unavailable change detection instead of silently clearing the count', async () => {
		apiFetch.mockImplementation( ( { path } ) => path === '/simplystatic/v1/unpushed-changes'
			? Promise.reject( new Error( 'offline' ) ) : Promise.resolve( actionResponse ) );
		renderPublishingControls( { isRunning: false } );
		await openNotifications();
		await screen.findByText( /Changes could not be checked/ );
		expect( screen.getByRole( 'combobox' ).value ).toBe( 'export' );
	} );

	it( 'keeps Full Site selected when the previous export failed', async () => {
		options.plan = 'pro';
		apiFetch.mockImplementation( ( { path } ) => {
			if ( '/simplystatic/v1/unpushed-changes' === path ) {
				return Promise.resolve( JSON.stringify( {
					status: 200,
					data: { total: 3, last_export_failed: true },
				} ) );
			}

			return Promise.resolve( actionResponse );
		} );
		renderPublishingControls( { isRunning: false, isPro: () => true } );

		await waitFor( () =>
			expect( screen.getByRole( 'combobox' ).value ).toBe( 'export' )
		);
	} );

	it( 'rejects a response without an explicit success status', async () => {
		actionResponse = JSON.stringify( { message: 'Ambiguous response' } );
		const { setters } = renderPublishingControls();

		fireEvent.click( screen.getByRole( 'button', { name: 'Cancel' } ) );

		await waitFor( () =>
			expect( global.alert ).toHaveBeenCalledWith( 'Ambiguous response' )
		);
		Object.values( setters ).forEach( ( setter ) =>
			expect( setter ).not.toHaveBeenCalled()
		);
	} );

	it( 'waits for a network import and clears its busy state on failure', async () => {
		options.is_multisite = true;
		options.selectable_sites = [ { blog_id: 2, name: 'Second site' } ];
		let rejectImport;
		const updateFromNetwork = jest.fn(
			() =>
				new Promise( ( resolve, reject ) => {
					rejectImport = reject;
				} )
		);
		const message = '<img src=x onerror="alert(1)">Import failed';
		const { container } = renderPublishingControls( { updateFromNetwork } );

		fireEvent.click( screen.getByText( 'Import settings' ) );

		await waitFor( () =>
			expect( screen.getAllByRole( 'combobox' ) ).toHaveLength( 2 )
		);
		fireEvent.change( screen.getAllByRole( 'combobox' )[ 1 ], {
			target: { value: '2' },
		} );
		fireEvent.click(
			screen.getByRole( 'button', { name: 'Import Settings' } )
		);

		await waitFor( () =>
			expect( updateFromNetwork ).toHaveBeenCalledWith( '2' )
		);
		expect(
			screen.getByRole( 'button', { name: 'Import Settings' } ).disabled
		).toBe( true );
		expect( screen.getByText( 'Importing settings…' ) ).not.toBeNull();

		await act( async () => {
			rejectImport( { data: { status: 500, message } } );
		} );

		await waitFor( () =>
			expect( global.alert ).toHaveBeenCalledWith( message )
		);
		expect(
			screen.queryByText( 'Importing settings…' )
		).toBeNull();
		expect(
			screen.getByRole( 'button', { name: 'Import Settings' } ).disabled
		).toBe( false );
		expect( container.querySelector( '[onerror]' ) ).toBeNull();
	} );
} );
