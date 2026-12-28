import type { OrderAlert, OrderAlertAnswer, PartnerBranch } from '../api/partner';
import type { PausableBranch } from '../api/pause';
import type { DispatchPerson, DispatchReply } from './fakeDispatch';
import type { PartnerFixture } from './partnerFixtures';

// The partner app's server (/v1/staff/alerts*, /v1/staff/app/bootstrap, /v1/owner/branches/{id}/pause) as the web's browser tests meet it. The shapes and the
// refusals are the frozen fixtures of the contract; the checks are made in the server's order (routes/api_partner.php,
// OrderAlertController, AppBootstrap): the store's feature, the permission, the record. Off by default, as in every store.
// Only types are imported, so Playwright can run it without the package's build.

export interface PartnerRequest {
  method: string;
  // /v1/staff/... without the query
  path: string;
  query: Record<string, string>;
  body?: Record<string, unknown> | null;
}

export interface PartnerPerson extends DispatchPerson {
  role: string;
}

// Where the answer was given
type AckVia = NonNullable<OrderAlertAnswer['ack_via']>;

export interface FakeAlert extends OrderAlert {
  answer: Pick<OrderAlertAnswer, 'acked_at' | 'acked_by' | 'ack_via' | 'ack_reason'>;
}

// A branch as the test keeps it. `pause` is there only while it is paused; the answers have the key (shownBranch).
export type FakePausable = Omit<PausableBranch, 'status' | 'pause'> & { status: string; pause?: { until: string } | null };

const MINUTES = [15, 30, 60, 120];
const MINUTE_MS = 60_000;

const UNANSWERED: FakeAlert['answer'] = { acked_at: null, acked_by: null, ack_via: null, ack_reason: null };

export class FakePartner {
  // The store's `partner_app` feature
  on = false;
  alerts: FakeAlert[] = [];
  branches: PartnerBranch[] = [];
  // The order as it is now: an alert is closed once its order moved on. undefined: the test keeps no orders.
  statusOf: (orderUuid: string) => string | undefined = () => undefined;
  // The branches that can be paused (GET /owner/branches), changed in place
  premises: FakePausable[] = [];
  private counter = 5000;
  // How far the server's clock is from this machine's
  private ahead = 0;
  private readonly fixture: (name: string) => PartnerFixture;

  constructor(fixture: (name: string) => PartnerFixture) {
    this.fixture = fixture;
  }

  // --- What a test starts from ----------------------------------------------------------------------------------

  // An alert like the contract's paid order ("Ko'rdim"), changed by `over`
  addAlert(over: Partial<FakeAlert> = {}): FakeAlert {
    const sample = (this.fixture('alerts.list').response.data.alerts as OrderAlert[]).find((alert) => alert.kind === 'seen')!;
    const alert: FakeAlert = { ...sample, id: ++this.counter, started_at: this.time(), answer: { ...UNANSWERED }, ...over };
    this.alerts.push(alert);
    return alert;
  }

  // From now on it is this time at the server, whatever this machine says
  setTime(iso: string): void {
    this.ahead = Date.parse(iso) - Date.now();
  }

  time(): string {
    return new Date(Date.now() + this.ahead).toISOString();
  }

  // Somebody else answers it, on another screen
  answerBy(alert: FakeAlert, person: { id: number; name: string } | null, via: AckVia = 'partner_app'): void {
    if (alert.answer.acked_at !== null || alert.state === 'void') return;
    alert.answer = { acked_at: this.time(), acked_by: person && { id: person.id, name: person.name }, ack_via: via, ack_reason: 'seen' };
    alert.version += 1;
    if (alert.state === 'ringing') alert.state = 'acked';
  }

  // --- Answers ----------------------------------------------------------------------------------------------------

  handle(req: PartnerRequest, person: PartnerPerson, via: AckVia = 'web'): DispatchReply | null {
    const list = req.method === 'GET' && req.path === '/v1/staff/alerts';
    const bootstrap = req.method === 'GET' && req.path === '/v1/staff/app/bootstrap';
    const ack = req.method === 'POST' ? /^\/v1\/staff\/alerts\/([^/]+)\/ack$/.exec(req.path) : null;
    const pause = req.method === 'POST' || req.method === 'DELETE' ? /^\/v1\/owner\/branches\/(\d+)\/pause$/.exec(req.path) : null;
    if (!list && !bootstrap && !ack && !pause) return null;
    if (!this.on) return this.reply('error.403.partner_app_off');
    if (pause) return this.pause(req, Number(pause[1]), person);
    this.closeMoved();
    if (bootstrap) return this.bootstrap(person);
    if (!person.permissions.includes('orders.manage')) return this.reply('error.403.forbidden');
    if (list) return this.list(req.query, person);
    const alert = this.alerts.find((one) => String(one.id) === ack![1] && this.within(one.branch_id, person));
    if (!alert) return this.reply('alerts.ack.404.not_found');
    if (alert.kind === 'accept' && alert.answer.acked_at === null && alert.state !== 'void') return this.reply('alerts.ack.422.decision_required');
    this.answerBy(alert, person, via);
    const { id, order_uuid, state, version } = alert;
    return this.reply('alerts.ack', { id, order_uuid, state, version, ...alert.answer });
  }

  // --- A branch's pause (6.8) ---------------------------------------------------------------------------------------

  // A branch of GET, POST and PATCH /owner/branches: the key `pause` only in a store with the partner app
  shownBranch<T extends FakePausable>(branch: T): T {
    const { pause = null, ...rest } = branch;
    return structuredClone(this.on ? { ...rest, pause } : rest) as T;
  }

  // PATCH /owner/branches/{id}: another status ends the pause and stands; the same one again is no change
  changeBranch(branch: FakePausable, change: Partial<FakePausable>): void {
    if (change.status !== undefined && change.status !== branch.status) delete branch.pause;
    Object.assign(branch, change);
    this.judge(branch);
  }

  // branches:end-pauses, which runs every minute
  endPauses(): void {
    for (const branch of this.premises) {
      if (branch.pause && Date.parse(branch.pause.until) <= Date.parse(this.time())) this.changeBranch(branch, { status: 'active' });
    }
  }

  private pause(req: PartnerRequest, id: number, person: PartnerPerson): DispatchReply {
    if (!person.permissions.includes('branches.manage')) return this.reply('error.403.forbidden');
    const { minutes, until_close: untilClose } = req.body ?? {};
    if (req.method === 'POST' && (minutes === undefined) === (untilClose === undefined)) return this.invalid('minutes', 'Pauza muddati yozilmagan.');
    if (minutes !== undefined && !MINUTES.includes(Number(minutes))) return this.invalid('minutes', "Pauza 15, 30, 60 yoki 120 daqiqa bo'ladi.");
    const branch = this.premises.find((one) => one.id === id && this.within(one.id, person));
    if (!branch) return this.reply('pause.start.404.not_found');
    if (req.method === 'DELETE') {
      if (!branch.pause) return this.paused('pause.end.not_paused', branch);
      this.changeBranch(branch, { status: 'active' });
      return this.paused('pause.end', branch);
    }
    if (!branch.pause && (branch.status !== 'active' || !branch.is_active)) return this.reply('pause.start.409.branch_not_open');
    let length = Number(minutes);
    if (untilClose) {
      if (branch.working_hours.all_day) return this.reply('pause.start.422.no_closing_time');
      const left = this.minutesToClose(branch);
      if (left === null) return this.reply('pause.start.422.outside_hours');
      length = left;
    }
    const until = new Date(Date.parse(this.time()) + length * MINUTE_MS);
    if (untilClose) until.setUTCSeconds(0, 0);
    Object.assign(branch, { status: 'temporarily_closed', is_open_now: false, pause: { until: until.toISOString() } });
    return this.paused('pause.start', branch);
  }

  private paused = (name: string, { id, status, is_open_now, pause = null }: FakePausable) => this.reply(name, { branch_id: id, status, is_open_now, pause, server_time: this.time() });

  private invalid(field: string, message: string): DispatchReply {
    const errors = { [field]: [message] };
    const { status, response } = this.fixture('error.422.validation');
    return { status, body: { ...response, message, errors, data: { ...response.data, errors } } };
  }

  private judge(branch: FakePausable): void {
    branch.is_open_now = branch.status === 'active' && branch.is_active && (branch.working_hours.all_day || this.minutesToClose(branch) !== null);
  }

  // Minutes to the end of the working hours the branch is in now; null: it is outside them
  private minutesToClose({ working_hours: { open, close, timezone } }: FakePausable): number | null {
    const minutes = (clock: string) => Number(clock.slice(0, 2)) * 60 + Number(clock.slice(3, 5));
    const now = minutes(new Intl.DateTimeFormat('en-GB', { timeZone: timezone, hour: '2-digit', minute: '2-digit', hourCycle: 'h23' }).format(new Date(this.time())));
    const [from, to] = [minutes(open!), minutes(close!)];
    const length = (to - from + 1440) % 1440;
    const passed = (now - from + 1440) % 1440;
    return passed < length ? length - passed : null;
  }

  private within = (branchId: number | null, person: PartnerPerson) => person.branchId === null || branchId === person.branchId;

  // A person who moves the order on has seen it (the listeners of the order's status, OrderAlerts)
  private closeMoved(): void {
    for (const alert of this.alerts) {
      const status = this.statusOf(alert.order_uuid);
      if (alert.state !== 'ringing' || status === undefined || status === (alert.kind === 'seen' ? 'accepted' : 'new')) continue;
      if (status === 'canceled') alert.state = 'void';
      else this.answerBy(alert, null, 'system');
    }
  }

  private list(query: Record<string, string>, person: PartnerPerson): DispatchReply {
    const branch = query.branch_id === undefined ? null : Number(query.branch_id);
    if (branch !== null && !this.within(branch, person)) return this.reply('alerts.list.404.not_found');
    const alerts = this.alerts
      .filter((alert) => alert.state === 'ringing' && this.within(alert.branch_id, person) && (branch === null || alert.branch_id === branch))
      .map((alert) => Object.fromEntries(Object.entries(alert).filter(([key]) => key !== 'answer')));
    return this.reply('alerts.list', { alerts, server_time: this.time() });
  }

  private bootstrap(person: PartnerPerson): DispatchReply {
    if (person.role !== 'owner' && person.role !== 'manager') return this.reply('app.bootstrap.403.role_not_supported');
    return this.reply('app.bootstrap', {
      user: { id: person.id, name: person.name, role: person.role, branch_id: person.branchId },
      branches: this.branches.filter((branch) => this.within(branch.id, person)),
      permissions: person.permissions,
    });
  }

  private reply(name: string, data?: Record<string, unknown>): DispatchReply {
    const { status, response } = this.fixture(name);
    return structuredClone({ status, body: data ? { ...response, data: { ...response.data, ...data } } : response });
  }
}
