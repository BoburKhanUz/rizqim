import { complaintsLinkLeavesTheTextAlone, rankingLinkLeavesTheSearchFieldAlone } from '../tapAreasFlow'
import { test } from './sessionServer'

for (const width of [320, 390]) {
  test(`the link above the search field of the stores, ${width} px`, async ({ page, api, session }) => {
    void api
    session.hold()
    await rankingLinkLeavesTheSearchFieldAlone(page, width)
  })

  test(`the complaints link in the seller’s text, ${width} px`, async ({ page, api, session }) => {
    session.hold()
    await complaintsLinkLeavesTheTextAlone(page, api.store.uuid, width)
  })
}
