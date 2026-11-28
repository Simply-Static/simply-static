export function getDiagnosticGroups( configs = {} ) {
	return Object.entries( configs )
		.map( ( [ title, entries ] ) => ( {
			title,
			checks: Object.entries( entries || {} )
				.filter(
					( [ , check ] ) =>
						check?.test !== undefined && check.test !== null
				)
				.map( ( [ name, check ] ) => ( {
					name,
					passed: !! check.test,
					message: check.test ? check.description : check.error,
				} ) ),
		} ) )
		.filter( ( group ) => group.checks.length );
}

export function getDiagnosticSummary( configs, passedChecks ) {
	const { __, sprintf } = wp.i18n;
	const checks = getDiagnosticGroups( configs ).flatMap(
		( group ) => group.checks
	);
	const total = checks.length;
	const passed = checks.filter( ( check ) => check.passed ).length;
	const issue = checks.find( ( check ) => ! check.passed );
	let label;
	let icon = 'help';
	if ( total ) {
		label = sprintf(
			/* translators: 1: Number of checks passed, 2: Total number of checks. */
			__( '%1$d of %2$d passed', 'simply-static' ),
			passed,
			total
		);
		icon = issue ? 'warning' : 'check';
	} else if ( passedChecks === 'unavailable' ) {
		label = __( 'Diagnostics are unavailable.', 'simply-static' );
	} else if ( passedChecks === 'empty' ) {
		label = __( 'No checks were returned.', 'simply-static' );
	} else {
		label = __( 'Loading checks…', 'simply-static' );
	}
	return {
		total,
		passed,
		issue,
		label,
		icon,
		href: issue ? '#diagnostics?filter=issues' : '#diagnostics',
	};
}
