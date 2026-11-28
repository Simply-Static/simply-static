import StudioIcon from './StudioIcon';

export default function FieldHelp( { question, children } ) {
    return <details className="ss-field-help">
        <summary className="ss-help-trigger"><StudioIcon name="help" />{ question }</summary>
        <div className="ss-help-content">{ children }</div>
    </details>;
}
