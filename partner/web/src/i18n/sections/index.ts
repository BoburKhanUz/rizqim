import { audit } from './audit';
import { banquets } from './banquets';
import { banquetops } from './banquetops';
import { banquetpay } from './banquetpay';
import { billing } from './billing';
import { bookings } from './bookings';
import { combos } from './combos';
import { costingReports } from './costingReports';
import { couriers } from './couriers';
import { couriersCash } from './couriersCash';
import { complaints } from './complaints';
import { corporate } from './corporate';
import { costing } from './costing';
import { customerstats } from './customerstats';
import { dailymenu } from './dailymenu';
import { darkkitchen } from './darkkitchen';
import { daystory } from './daystory';
import type { SectionMessages } from './define';
import { fiscal } from './fiscal';
import { format } from './format';
import { hostess } from './hostess';
import { kds } from './kds';
import { fiscalterminal } from './fiscalterminal';
import { floor } from './floor';
import { management } from './management';
import { marketing } from './marketing';
import { menu } from './menu';
import { menuphoto } from './menuphoto';
import { nasiyareminder } from './nasiyareminder';
import { orders } from './orders';
import { permissions } from './permissions';
import { photo } from './photo';
import { possetup } from './possetup';
import { poslan } from './poslan';
import { possign } from './possign';
import { quickstick } from './quickstick';
import { qrpayments } from './qrpayments';
import { reports } from './reports';
import { salesinsight } from './salesinsight';
import { shifts } from './shifts';
import { staffpay } from './staffpay';
import { stockphoto } from './stockphoto';
import { stockReceipts } from './stockReceipts';
import { stockCounts } from './stockCounts';
import { stockControl } from './stockControl';
import { statement } from './statement';
import { stock } from './stock';
import { syncerrors } from './syncerrors';
import { takeaway } from './takeaway';
import { tips } from './tips';
import { vouchers } from './vouchers';
import { waiter } from './waiter';

// Every section of texts. A new area adds its file here (one import, one entry, one line in the type below).
export const SECTIONS = { orders, menu, menuphoto, management, reports, fiscal, fiscalterminal, floor, possetup, bookings, shifts, permissions, billing, audit, format, dailymenu, staffpay, hostess, tips, quickstick, kds, takeaway, combos, poslan, corporate, qrpayments, vouchers, banquetpay, darkkitchen, banquetops, banquets, possign, salesinsight, statement, marketing, customerstats, waiter, nasiyareminder, costing, costingReports, stock, stockReceipts, stockCounts, stockControl, syncerrors, couriers, couriersCash, complaints, daystory, photo, stockphoto } as const;

export type AllSectionMessages = SectionMessages<typeof orders> &
  SectionMessages<typeof stock> &
  SectionMessages<typeof stockReceipts> &
  SectionMessages<typeof stockCounts> &
  SectionMessages<typeof stockControl> &
  SectionMessages<typeof syncerrors> &
  SectionMessages<typeof menu> &
  SectionMessages<typeof photo> &
  SectionMessages<typeof menuphoto> &
  SectionMessages<typeof stockphoto> &
  SectionMessages<typeof management> &
  SectionMessages<typeof reports> &
  SectionMessages<typeof fiscal> &
  SectionMessages<typeof fiscalterminal> &
  SectionMessages<typeof floor> &
  SectionMessages<typeof possetup> &
  SectionMessages<typeof bookings> &
  SectionMessages<typeof shifts> &
  SectionMessages<typeof permissions> &
  SectionMessages<typeof billing> &
  SectionMessages<typeof audit> &
  SectionMessages<typeof format> &
  SectionMessages<typeof dailymenu> &
  SectionMessages<typeof staffpay> &
  SectionMessages<typeof hostess> &
  SectionMessages<typeof tips> &
  SectionMessages<typeof quickstick> &
  SectionMessages<typeof kds> &
  SectionMessages<typeof takeaway> &
  SectionMessages<typeof combos> &
  SectionMessages<typeof poslan> &
  SectionMessages<typeof possign> &
  SectionMessages<typeof corporate> &
  SectionMessages<typeof qrpayments> &
  SectionMessages<typeof vouchers> &
  SectionMessages<typeof banquetpay> &
  SectionMessages<typeof darkkitchen> &
  SectionMessages<typeof banquetops> &
  SectionMessages<typeof banquets> &
  SectionMessages<typeof salesinsight> &
  SectionMessages<typeof statement> &
  SectionMessages<typeof marketing> &
  SectionMessages<typeof customerstats> &
  SectionMessages<typeof waiter> &
  SectionMessages<typeof nasiyareminder> &
  SectionMessages<typeof costingReports> &
  SectionMessages<typeof couriers> &
  SectionMessages<typeof daystory> &
  SectionMessages<typeof couriersCash> &
  SectionMessages<typeof complaints> &
  SectionMessages<typeof costing>;
