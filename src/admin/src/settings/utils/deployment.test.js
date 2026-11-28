import { canConfigureDeployment } from './deployment';

it.each( [
	[ false, undefined, true ],
	[ true, undefined, false ],
	[ true, true, true ],
] )(
	'resolves deployment settings for Studio=%s with override=%s',
	( studio, override, expected ) => {
		expect( canConfigureDeployment( studio, override ) ).toBe( expected );
	}
);
