import StudioIcon from './StudioIcon';
import {Button} from "@wordpress/components";
const {__} = wp.i18n;
function GenerateButtons(props) {
    const { children, canGenerate, isStarting, isPaused, isDelayed, startExport, cancelExport, pauseExport, resumeExport, buttonLabel } = props;
    const hasPauseFeature = typeof pauseExport === 'function';
    const hasCancelFeature = typeof cancelExport === 'function';
    const hasResumeFeature = typeof resumeExport === 'function';
    const hasExportFeature = typeof startExport === 'function';

    return <div className="generate-buttons-container">
        {isStarting && <Button disabled className="generate ss-starting-button">
            <StudioIcon name="refresh" className="ss-starting-spinner" />{__('Starting push…', 'simply-static')}
        </Button>}
        {canGenerate && hasExportFeature && <Button onClick={startExport} disabled={!!isDelayed} className="generate">
            <StudioIcon name="publish"/>{buttonLabel || __('Push', 'simply-static')}
            {isDelayed > 0 && <> {isDelayed}s</>}
        </Button>}
        {!canGenerate && !isStarting && <>
            {!isPaused && hasPauseFeature && <Button
                className="ss-export-action ss-export-pause"
                onClick={pauseExport}>
                <StudioIcon name="pause"/>{__('Pause', 'simply-static')}
            </Button>
            }
            {isPaused && hasResumeFeature && <Button
                className="ss-export-action ss-export-resume"
                onClick={resumeExport}>
                <StudioIcon name="play"/>{__('Resume', 'simply-static')}
            </Button>
            }
            { hasCancelFeature && <Button
                onClick={cancelExport}
                className="ss-export-action ss-export-cancel"
            >
                <StudioIcon name="stop"/>{__('Cancel', 'simply-static')}
            </Button> }
        </>}
        {children}
    </div>
}

export default GenerateButtons;
