import { createIcon } from '@chakra-ui/react';
import {
    AttachmentIcon,
    BellIcon,
    CheckCircleIcon,
    ChevronDownIcon,
    ChevronRightIcon,
    CopyIcon,
    DeleteIcon,
    DownloadIcon,
    EditIcon,
    ExternalLinkIcon,
    LinkIcon,
    ChatIcon,
    LockIcon,
    HamburgerIcon,
    QuestionOutlineIcon,
    RepeatIcon,
    SearchIcon,
    SettingsIcon,
    SmallAddIcon,
    SmallCloseIcon,
    WarningTwoIcon
} from '@chakra-ui/icons';

// These site-operation glyphs share their geometry with Static Studio's public icons.
const PublishIcon = createIcon( {
    displayName: 'PublishIcon', viewBox: '0 0 640 512',
    path: <>
        <path d="M144 480C64.5 480 0 415.5 0 336c0-62.8 40.2-116.2 96.2-135.9c-.1-2.7-.2-5.4-.2-8.1c0-88.4 71.6-160 160-160c59.3 0 111 32.2 138.7 80.2C409.9 102 428.3 96 448 96c53 0 96 43 96 96c0 12.2-2.3 23.8-6.4 34.6C596 238.4 640 290.1 640 352c0 70.7-57.3 128-128 128l-368 0zm79-217c-9.4 9.4-9.4 24.6 0 33.9s24.6 9.4 33.9 0l39-39L296 392c0 13.3 10.7 24 24 24s24-10.7 24-24l0-134.1 39 39c9.4 9.4 24.6 9.4 33.9 0s9.4-24.6 0-33.9l-80-80c-9.4-9.4-24.6-9.4-33.9 0l-80 80z" fill="currentColor" />
    </>,
} );
const PlayIcon = createIcon( {
    displayName: 'PlayIcon', viewBox: '0 0 24 24',
    path: <>
        <path d="M5,3L19,12L5,21L5,3Z" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" />
    </>,
} );
const ActivityIcon = createIcon( {
    displayName: 'ActivityIcon', viewBox: '0 0 100 100',
    path: <>
        <path d="M66.667,16.667l8.333,-0c4.572,-0 8.333,3.761 8.333,8.333l0,58.333c0,4.572 -3.761,8.334 -8.333,8.334l-50,-0c-4.572,-0 -8.333,-3.762 -8.333,-8.334l-0,-58.333c-0,-4.572 3.761,-8.333 8.333,-8.333l8.333,-0" fill="none" stroke="currentColor" strokeWidth="8.33" strokeLinecap="round" strokeLinejoin="round" />
        <path d="M66.667,12.5c-0,-2.3 -1.867,-4.167 -4.167,-4.167l-25,0c-2.3,0 -4.167,1.867 -4.167,4.167l0,8.333c0,2.3 1.867,4.167 4.167,4.167l25,0c2.3,0 4.167,-1.867 4.167,-4.167l-0,-8.333Z" fill="none" stroke="currentColor" strokeWidth="8.33" strokeLinecap="round" strokeLinejoin="round" />
    </>,
} );
const PauseIcon = createIcon( { displayName: 'PauseIcon', viewBox: '0 0 24 24',
    path: <path fill="currentColor" d="M6 4h4v16H6zm8 0h4v16h-4z" /> } );
const StopIcon = createIcon( { displayName: 'StopIcon', viewBox: '0 0 24 24',
    path: <rect x="5" y="5" width="14" height="14" rx="2" fill="currentColor" /> } );

const glyphs = {
    activity: ActivityIcon,
    attachment: AttachmentIcon,
    add: SmallAddIcon,
    alerts: BellIcon,
    check: CheckCircleIcon,
    close: SmallCloseIcon,
    copy: CopyIcon,
    lock: LockIcon,
    delete: DeleteIcon,
    down: ChevronDownIcon,
    download: DownloadIcon,
    edit: EditIcon,
    environment: CopyIcon,
    external: ExternalLinkIcon,
    link: LinkIcon,
    language: ChatIcon,
    help: QuestionOutlineIcon,
    next: ChevronRightIcon,
    pause: PauseIcon,
    stop: StopIcon,
    play: PlayIcon,
    publish: PublishIcon,
    refresh: RepeatIcon,
    search: SearchIcon,
    settings: SettingsIcon,
    menu: HamburgerIcon,
    warning: WarningTwoIcon,
};

export default function StudioIcon( { name, className = '' } ) {
    const Glyph = glyphs[ name ];
    return Glyph ? <Glyph aria-hidden="true" focusable="false" className={ 'ss-icon ss-icon-' + name + ' ' + className } /> : null;
}
