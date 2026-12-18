import assert from 'node:assert/strict'
import { test } from 'node:test'
import { rosterSquads, updateSquadMembers } from '../../resources/js/utils/rosterSquads.ts'

const members = [1, 2, 3].map(id => ({ application_id: id, squad_id: 7, name: 'Member ' + id }))
const slot = (id, party, extra) => ({ id, assigned_character_id: id, assignment_application_id: id, slot_kind: 'roster', group_key: party, ...extra })

test('squad checks follow actual party placements as players join, move and return to the queue', () => {
    const status = (...slots) => rosterSquads(members, slots).bySquad.get(7).status
    assert.equal(status(slot(1, 'A')), 'waiting')
    assert.equal(status(slot(1, 'A'), slot(2, 'A')), 'partial')
    assert.equal(status(slot(1, 'A'), slot(2, 'B')), 'split')
    assert.equal(status(slot(1, 'A'), slot(2, 'A'), slot(3, 'B')), 'split')
    assert.equal(status(slot(1, 'A'), slot(2, 'A'), slot(3, 'fill', { slot_kind: 'fill_in', filled_group_key: 'A' })), 'together')
    const bench = slot(2, 'bench', { slot_kind: 'bench' })
    const index = rosterSquads(members, [slot(1, 'A'), bench, slot(4, 'B'), slot(3, 'B', { assigned_character_id: null })])
    assert.equal(index.bySquad.get(7).status, 'waiting')
    assert.deepEqual([...index.bySlot.keys()], [1, 2])
})

test('changing squads and withdrawing update the remaining squadmates immediately', () => {
    const changed = updateSquadMembers(members, { ...members[2], squad_id: 8 })
    const placements = [slot(1, 'A'), slot(2, 'A'), slot(3, 'B')]
    const index = rosterSquads(changed, placements)
    assert.equal(index.bySquad.get(7).status, 'together')
    assert.equal(index.bySquad.get(8).status, 'together')
    const remaining = updateSquadMembers(changed, { application_id: 2, squad_id: null })
    assert.deepEqual(rosterSquads(remaining, placements).bySquad.get(7).members, [members[0]])
})
