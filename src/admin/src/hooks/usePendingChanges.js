import { useEffect, useRef, useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';

export default function usePendingChanges( enabled, running, lastExportEnd ) {
	const [ summary, setSummary ] = useState( {
		state: 'loading',
		total: null,
		fullRequired: false,
	} );
	const [ revision, setRevision ] = useState( 0 );
	const checkedAt = useRef( 0 );
	const refresh = () => setRevision( ( value ) => value + 1 );

	useEffect( () => {
		if ( ! enabled ) {
			return;
		}
		let current = true;
		checkedAt.current = Date.now();
		apiFetch( { path: '/simplystatic/v1/unpushed-changes', method: 'GET' } )
			.then( ( response ) => {
				const result =
					typeof response === 'string'
						? JSON.parse( response )
						: response;
				const data = result?.data;
				if (
					Number( result?.status ) !== 200 ||
					! Number.isSafeInteger( data?.total ) ||
					data.total < 0 ||
					data.detection_available === false
				) {
					throw new Error( 'Invalid change summary' );
				}
				if ( current ) {
					setSummary( {
						state: 'ready',
						total: data.total,
						fullRequired: data.full_export_required === true,
						details: data.details_available === true,
						lastExportFailed: !! data.last_export_failed,
						counts: {
							content: data.modified_count,
							media: data.media_count,
							deleted: data.deleted_count,
						},
						reason: Array.isArray( data.full_export_reasons )
							? data.full_export_reasons
									.map( ( reason ) =>
										typeof reason === 'string'
											? reason
											: reason?.message
									)
									.find(
										( reason ) =>
											typeof reason === 'string' && reason
									)
							: '',
					} );
				}
			} )
			.catch( () => {
				if ( current ) {
					setSummary( ( previous ) => ( {
						...previous,
						state: 'unavailable',
						total: null,
						details: false,
					} ) );
				}
			} );
		return () => {
			current = false;
		};
	}, [ enabled, running, lastExportEnd, revision ] );

	function onCleared( response ) {
		if ( Number.isSafeInteger( response?.total ) && response.total >= 0 ) {
			setSummary( ( previous ) => ( {
				...previous,
				total: response.total,
			} ) );
		}
		refresh();
	}
	function refreshIfStale() {
		if (
			Date.now() - checkedAt.current > 15000 ||
			summary.state === 'unavailable'
		) {
			refresh();
		}
	}
	return { ...summary, onCleared, refreshIfStale, refresh };
}
