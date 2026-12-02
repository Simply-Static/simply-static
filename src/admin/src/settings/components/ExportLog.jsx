import {
	useCallback,
	useContext,
	useEffect,
	useRef,
	useState,
} from '@wordpress/element';
import { SettingsContext } from '../context/SettingsContext';
import apiFetch from '@wordpress/api-fetch';
import useInterval from '../../hooks/useInterval';
import DataTable from 'react-data-table-component';
import { Notice, Spinner } from '@wordpress/components';
import StudioIcon from './StudioIcon';
import { getSafeLogUrl, parseLogResponse, toInertLogText } from '../utils/log';

const { __ } = wp.i18n;
const SEARCH_DEBOUNCE_MS = 300;
const DEFAULT_PER_PAGE = 25;
const MAX_PER_PAGE = 200;

function ExportNotes( { row } ) {
	const additional = row.additional_crawlers;
	if ( !additional?.length ) return <span>{ toInertLogText( row.notes ) }</span>;

	return <div className="ss-export-notes">
		<span>{ toInertLogText( row.notes_preview ) }</span>{ ' ' }
		<details>
			<summary>
				<span aria-hidden="true">+{ additional.length }</span>
				<span className="screen-reader-text">{ wp.i18n.sprintf(
					wp.i18n._n( '%d additional crawler', '%d additional crawlers', additional.length, 'simply-static' ), additional.length
				) }</span>
			</summary>
			<ul>{ additional.map( note => <li key={ note }>{ toInertLogText( note ) }</li> ) }</ul>
		</details>
	</div>;
}

function ExportLog( { filters, setFilters, onCounts } ) {
	const { errorsOnly, search: filterText } = filters;
	const { isRunning, lastExportEnd, blogId, isPro } = useContext( SettingsContext );
	const [ exportLog, setExportLog ] = useState( {
		static_pages: [],
		total_static_pages: 0,
	} );
	const [ loadingExportLog, setLoadingExportLog ] = useState( true );
	const [ exportLogError, setExportLogError ] = useState( '' );
	const [ perPageExportLog, setPerPageExportLog ] =
		useState( DEFAULT_PER_PAGE );
	const [ exportPage, setExportPage ] = useState( 1 );
	const pro = isPro();
	const [ exportType, setExportType ] = useState( 'export' );
	const [ exportTypeId, setExportTypeId ] = useState( null );
	const currentPage = useRef( 1 );
	const currentPerPage = useRef( DEFAULT_PER_PAGE );
	const currentSearch = useRef( '' );
	const exportLogRequest = useRef( { controller: null, sequence: 0 } );
	const previousSearch = useRef( filterText );
	const previousPush = useRef( { isRunning, lastExportEnd } );
	const isMounted = useRef( true );

	const cancelExportLogRequest = useCallback( () => {
		exportLogRequest.current.sequence += 1;
		if ( exportLogRequest.current.controller ) {
			exportLogRequest.current.controller.abort();
		}
		exportLogRequest.current.controller = null;
	}, [] );

	const getExportLog = useCallback(
		( {
			page = currentPage.current,
			perPage = currentPerPage.current,
			search = currentSearch.current,
			showLoading = true,
			cancelPrevious = true,
		} = {} ) => {
			const safePage = Math.max( 1, Number.parseInt( page, 10 ) || 1 );
			const safePerPage = Math.min(
				MAX_PER_PAGE,
				Math.max(
					1,
					Number.parseInt( perPage, 10 ) || DEFAULT_PER_PAGE
				)
			);
			const safeSearch = typeof search === 'string' ? search : '';

			if ( ! cancelPrevious && exportLogRequest.current.controller ) {
				return Promise.resolve( null );
			}

			if ( cancelPrevious ) {
				cancelExportLogRequest();
			}

			const controller =
				typeof AbortController !== 'undefined'
					? new AbortController()
					: null;
			const sequence = exportLogRequest.current.sequence + 1;
			exportLogRequest.current = { controller, sequence };

			if ( showLoading ) {
				setLoadingExportLog( true );
			}
			setExportLogError( '' );

			const request = {
				path: `/simplystatic/v1/export-log?page=${ safePage }&per_page=${ safePerPage }&blog_id=${ encodeURIComponent(
					blogId
				) }&is_network_admin=${
					options.is_network
				}&search=${ encodeURIComponent( safeSearch ) }&errors_only=${ errorsOnly ? 1 : 0 }`,
				method: 'GET',
			};
			if ( controller ) {
				request.signal = controller.signal;
			}

			return apiFetch( request )
				.then( ( resp ) => {
					const json = parseLogResponse( resp );
					if (
						! json ||
						! json.data ||
						typeof json.data !== 'object'
					) {
						throw new Error(
							__(
								'Invalid export log response.',
								'simply-static'
							)
						);
					}

					if (
						! isMounted.current ||
						sequence !== exportLogRequest.current.sequence
					) {
						return null;
					}

					const data = json.data;
					if ( data.status_codes ) {
						const codes = data.status_codes;
						onCounts( {
							total: Object.values( codes ).reduce( ( total, count ) => total + Number( count ), 0 ),
							errors: Number( codes[ 4 ] || 0 ) + Number( codes[ 5 ] || 0 ),
						} );
					}
					setExportLog( ( previous ) => ( {
						...previous,
						...data,
						static_pages: Array.isArray( data.static_pages )
							? data.static_pages
							: previous.static_pages,
						total_static_pages:
							Number.parseInt( data.total_static_pages, 10 ) || 0,
					} ) );
					currentPage.current = safePage;
					setExportPage( safePage );

					return data;
				} )
				.catch( ( error ) => {
					if ( ! error || error.name !== 'AbortError' ) {
						if (
							isMounted.current &&
							sequence === exportLogRequest.current.sequence
						) {
							onCounts( null );
							setExportLogError(
								error && error.message
									? error.message
									: __(
											'Could not load the export log.',
											'simply-static'
									  )
							);
						}
					}

					return null;
				} )
				.finally( () => {
					if ( sequence === exportLogRequest.current.sequence ) {
						exportLogRequest.current.controller = null;
						if ( isMounted.current ) {
							setLoadingExportLog( false );
						}
					}
				} );
		},
		[ blogId, cancelExportLogRequest, errorsOnly, onCounts ]
	);

	const fetchExportType = useCallback( () => {
		return apiFetch( {
			path: '/simplystatic/v1/export-type',
			method: 'GET',
		} )
			.then( ( response ) => {
				const json = parseLogResponse( response );
				if ( json && json.status === 200 && json.data ) {
					setExportType( json.data.export_type );
					setExportTypeId( json.data.export_type_id );
				}
			} )
			.catch( () => {
				setExportType( options.last_export_end ? 'Update' : 'export' );
				setExportTypeId( null );
			} );
	}, [] );

	useEffect( () => {
		isMounted.current = true;

		return () => {
			isMounted.current = false;
			cancelExportLogRequest();
		};
	}, [ cancelExportLogRequest ] );

	useEffect( () => {
		const searchChanged = previousSearch.current !== filterText;
		previousSearch.current = filterText;
		currentSearch.current = filterText;
		currentPage.current = 1;
		setExportPage( 1 );
		const load = () => getExportLog( { page: 1, search: filterText } );
		if ( searchChanged ) {
			cancelExportLogRequest();
			const timer = window.setTimeout( load, SEARCH_DEBOUNCE_MS );
			return () => window.clearTimeout( timer );
		}
		load();
	}, [ filterText, getExportLog, cancelExportLogRequest ] );

	useEffect( () => {
		if ( pro ) fetchExportType();
	}, [ fetchExportType, pro, isRunning, lastExportEnd ] );

	useEffect( () => {
		const previous = previousPush.current;
		if ( previous.isRunning !== isRunning || previous.lastExportEnd !== lastExportEnd ) {
			getExportLog( { showLoading: false } );
		}
		previousPush.current = { isRunning, lastExportEnd };
	}, [ isRunning, lastExportEnd, getExportLog ] );

	useInterval(
		() => {
			if ( !document.hidden ) getExportLog( { showLoading: false, cancelPrevious: false } );
		},
		isRunning ? 5000 : options.can_generate === false ? 10000 : null
	);

	const handlePageChange = ( page ) => {
		currentPage.current = page;
		setExportPage( page );
		getExportLog( { page } );
	};

	const handlePerRowsChange = ( newPerPage, page ) => {
		currentPerPage.current = newPerPage;
		currentPage.current = page;
		setPerPageExportLog( newPerPage );
		setExportPage( page );
		getExportLog( { page, perPage: newPerPage } );
	};

	const baseColumns = [
		{
			id: 'code',
			name: __( 'Code', 'simply-static' ),
			selector: ( row ) => row.code,
			sortable: true,
			width: '94px',
			cell: row => <span className={ 'ss-http-code code-' + Math.floor( row.code / 100 ) }>{ row.code || '—' }</span>,
		},
		{
			id: 'url',
			name: __( 'URL', 'simply-static' ),
			selector: ( row ) => {
				const raw = row && typeof row.url === 'string' ? row.url : '';
				if ( ! raw ) {
					return <span>-</span>;
				}

				const safeUrl = getSafeLogUrl( raw );
				if ( ! safeUrl ) {
					return <span>{ raw }</span>;
				}

				return (
					<a
						target="_blank"
						rel="noopener noreferrer"
						href={ safeUrl.href }
					>
						{ safeUrl.label }
					</a>
				);
			},
			sortable: true,
			sortFunction: ( rowA, rowB ) =>
				String( ( rowA && rowA.url ) || '' ).localeCompare(
					String( ( rowB && rowB.url ) || '' )
				),
			minWidth: '125px',
			grow: 1.25,
			wrap: true,
		},
	];

	const exportTypeColumn = {
		id: 'type',
		name: __( 'Export Type', 'simply-static' ),
		selector: () => {
			if ( exportType === 'Build' || exportType === 'Single' ) {
				return `${ exportType } (ID: ${ exportTypeId })`;
			}
			return exportType;
		},
		sortable: true,
		width: '128px',
	};

	const notesColumn = {
		id: 'notes',
		name: __( 'Notes', 'simply-static' ),
		wrap: true,
		cell: row => <ExportNotes key={ row.id ?? row.url } row={ row } />,
		sortable: true,
		sortFunction: ( rowA, rowB ) =>
			toInertLogText( rowA && rowA.notes ).localeCompare(
				toInertLogText( rowB && rowB.notes )
			),
		minWidth: '160px',
	};

	const columns = pro
		? [ ...baseColumns, exportTypeColumn, notesColumn ]
		: [ ...baseColumns, notesColumn ];

	return (
		<div className="log-table-container ss-data-table">
			<div className="ss-table-toolbar">
				<label className="ss-log-search">
					<StudioIcon name="search" />
					<span className="screen-reader-text">{ __( 'Search export log', 'simply-static' ) }</span>
					<input type="search" placeholder={ __( 'Search URLs…', 'simply-static' ) } value={ filterText }
						onChange={ event => setFilters( { ...filters, search: event.target.value } ) } />
				</label>
				<label className="ss-log-filter"><input type="checkbox" checked={ errorsOnly }
					onChange={ event => setFilters( { ...filters, errorsOnly: event.target.checked } ) } />
					{ __( 'HTTP errors only', 'simply-static' ) }
				</label>
			</div>
			{ exportLogError && (
				<Notice status="error" isDismissible={ false }>
					<p>{ exportLogError }</p>
				</Notice>
			) }
			<span className="ss-compact-sort-label">{ __( 'Sort by', 'simply-static' ) }</span>
			<DataTable
				ariaLabel={ __( 'Export Log', 'simply-static' ) }
				fixedHeader
				headerSeparator={ false }
				fixedHeaderScrollHeight="clamp(360px, 65vh, 800px)"
				persistTableHead
				noDataComponent={ exportLogError ? <span /> : <p className="ss-empty-log">
					{ filterText || errorsOnly ? __( 'No URLs match these filters.', 'simply-static' ) : __( 'Exported URLs will appear here after a push.', 'simply-static' ) }
				</p> }
				columns={ columns }
				data={ exportLog.static_pages || [] }
				pagination
				paginationServer
				paginationPage={ exportPage }
				paginationTotalRows={ exportLog.total_static_pages }
				paginationPerPage={ perPageExportLog }
				paginationRowsPerPageOptions={ [ 25, 50, 100, 200 ] }
				progressPending={ loadingExportLog }
				progressComponent={
					<div style={ { padding: '24px', textAlign: 'center' } }>
						<Spinner />
						<div style={ { marginTop: '8px' } }>
							{ __( 'Loading…', 'simply-static' ) }
						</div>
					</div>
				}
				onChangeRowsPerPage={ handlePerRowsChange }
				onChangePage={ handlePageChange }
			/>
		</div>
	);
}

export default ExportLog;
