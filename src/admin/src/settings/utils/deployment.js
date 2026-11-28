export function canConfigureDeployment(
	isStudio,
	allowStudioDeploymentSettings
) {
	return ! isStudio || !! allowStudioDeploymentSettings;
}

export function getDeploymentOptions() {
	const { __ } = wp.i18n;
	return [
		{ label: __( 'ZIP Archive', 'simply-static' ), value: 'zip' },
		{ label: __( 'Local Directory', 'simply-static' ), value: 'local' },
		{
			label: __( 'Static Studio', 'simply-static' ),
			value: 'simply-static-studio',
		},
		{ label: __( 'FTP', 'simply-static' ), value: 'ftp' },
		{ label: __( 'SFTP', 'simply-static' ), value: 'sftp' },
		{ label: __( 'GitHub', 'simply-static' ), value: 'github' },
		{ label: __( 'AWS S3', 'simply-static' ), value: 'aws-s3' },
		{ label: __( 'Bunny CDN', 'simply-static' ), value: 'cdn' },
		{ label: __( 'Tiiny.host', 'simply-static' ), value: 'tiiny' },
	];
}
