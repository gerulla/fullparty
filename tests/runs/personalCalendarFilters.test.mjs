import assert from 'node:assert/strict'
import { test } from 'node:test'
import { emptyCalendarFilters, filterPersonalCalendar } from '../../resources/js/utils/personalCalendarFilters.ts'

test('calendar filters combine participation or bookmarks with host, activity type and group', () => {
    const run = (id, host, group, type, status, saved = false) => ({
        id, organized_by: { id: host }, group: { id: group }, activity_type: { id: type },
        participation_status: status, is_saved: saved,
    })
    const runs = [
        run(1, 8, 10, 20, 'assigned', true),
        run(2, 8, 11, 21, 'on_bench'),
        run(3, 8, 10, 20, 'pending'),
        run(4, 7, 10, 20, 'on_bench'),
        run(5, 8, 12, 20, 'on_bench'),
        run(6, 8, 10, 22, null, true),
        { ...run(7, 8, 10, 20, null, true), is_following: true },
        { ...run(8, 7, 11, 20, null), is_following: true },
    ]
    const ids = selections => filterPersonalCalendar(runs, { ...emptyCalendarFilters(), ...selections }, 8).map(run => run.id)
    assert.deepEqual(ids({}), [1, 2, 3, 4, 5, 6, 7, 8])
    assert.deepEqual(ids({ statuses: ['bookmarked'] }), [1, 6, 7])
    assert.deepEqual(ids({ statuses: ['following'] }), [7, 8])
    assert.deepEqual(ids({
        statuses: ['on_bench', 'bookmarked'], hostedByMe: true,
        activityTypes: [{ id: 20 }, { id: 21 }], groups: [{ id: 10 }, { id: 11 }],
    }), [1, 2, 7])
})
