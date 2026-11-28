const { __ } = wp.i18n;

export default function VersionInfo() {
    return <span className="ss-version-info">
        { __( 'Simply Static', 'simply-static' ) } { options.version }
        { options.version_pro && <> · { __( 'Pro', 'simply-static' ) } { options.version_pro }</> }
        { options.version_studio && <> · { __( 'Studio', 'simply-static' ) } { options.version_studio }</> }
    </span>;
}
