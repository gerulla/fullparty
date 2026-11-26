import assert from 'node:assert/strict';
import { test } from 'node:test';
import { availableActivityTypes } from '../../resources/js/utils/activityTypes.ts';

test('lists a single option per activity type across groups and versions', () => {
    const ba = { id: 10, slug: 'ba', draft_name: { en: 'The Baldesion Arsenal' } };
    const drs = { id: 20, slug: 'drs', draft_name: { en: 'Delubrum Reginae (Savage)' } };
    const runs = [ba, ba, drs, null, { id: null }].map(activity_type => ({ activity_type }));
    assert.deepEqual(availableActivityTypes(runs), [ba, drs]);
    assert.deepEqual(availableActivityTypes([]), []);
});
