import StudioIcon from '../components/StudioIcon';
import { Button, Notice } from '@wordpress/components';
import { useContext, useState } from '@wordpress/element';
import { SettingsContext } from '../context/SettingsContext';
import { getDiagnosticGroups } from '../utils/diagnostics';

const { __, sprintf } = wp.i18n;

export default function Diagnostics( { failuresOnly = false } ) {
    const { configs, passedChecks, resetDiagnostics } = useContext( SettingsContext );
    const [ busy, setBusy ] = useState( false );
    const [ error, setError ] = useState( '' );
    const groups = getDiagnosticGroups( configs );
    const checks = groups.flatMap( group => group.checks );
    const failed = checks.filter( item => !item.passed ).length;
    async function run() {
        setBusy( true );
        setError( '' );
        try { await resetDiagnostics(); }
        catch { setError( __( 'Could not refresh diagnostics. Try again.', 'simply-static' ) ); }
        finally { setBusy( false ); }
    }
    return <div className="inner-settings ss-diagnostics">
        <div className="ss-check-toolbar">
            <div className="ss-view-switch">
                <button type="button" aria-pressed={ !failuresOnly } onClick={ () => { window.location.hash = 'diagnostics'; } }>{ __( 'All checks', 'simply-static' ) } <b>{ checks.length }</b></button>
                <button type="button" aria-pressed={ failuresOnly } onClick={ () => { window.location.hash = 'diagnostics?filter=issues'; } }>{ __( 'Needs attention', 'simply-static' ) } <b>{ failed }</b></button>
            </div>
            <Button variant="secondary" icon={ <StudioIcon name="refresh" /> } disabled={ busy } onClick={ run }>{ busy ? __( 'Checking…', 'simply-static' ) : __( 'Run checks', 'simply-static' ) }</Button>
        </div>
        { error && <Notice status="error" isDismissible={ false }>{ error }</Notice> }
        { !checks.length && <p role="status">{ passedChecks === 'unavailable' ? __( 'Diagnostics are unavailable.', 'simply-static' ) :
            passedChecks === 'empty' ? __( 'No checks were returned.', 'simply-static' ) : __( 'Loading checks…', 'simply-static' ) }</p> }
        { !!checks.length && failuresOnly && !failed && <p role="status">{ __( 'All checks passed.', 'simply-static' ) }</p> }
        { groups.map( group => {
            const visible = group.checks.filter( check => !failuresOnly || !check.passed );
            if ( !visible.length ) return null;
            return <section className="ss-panel" key={ group.title }>
                <h2 className="ss-panel-heading">{ group.title }<small>{ sprintf( __( '%1$d of %2$d passed', 'simply-static' ), group.checks.filter( item => item.passed ).length, group.checks.length ) }</small></h2>
                { visible.map( check => <div key={ check.name } className="ss-check-row">
                    <StudioIcon name={ check.passed ? 'check' : 'warning' } className={ check.passed ? 'ss-check-good' : 'ss-check-bad' } />
                    <div><strong>{ check.name }</strong><p>{ check.message }</p></div>
                    <span className={ 'ss-status-pill ' + ( check.passed ? 'good' : 'warning' ) }>{ check.passed ? __( 'Passed', 'simply-static' ) : __( 'Needs attention', 'simply-static' ) }</span>
                </div> ) }
            </section>;
        } ) }
    </div>;
}
