import { Notice } from '@wordpress/components';

export default function StudioNotice( { heading, children } ) {
    return <Notice status="info" isDismissible={ false } className="studio-settings-notice">
        <h3>{ heading }</h3>
        <div className="studio-settings-notice__body">{ children }</div>
    </Notice>;
}
