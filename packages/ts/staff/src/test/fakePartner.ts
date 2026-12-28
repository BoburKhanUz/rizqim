import type { OrderAlert, OrderAlertAnswer, PartnerBranch } from '../api/partner';
import type { DispatchPerson, DispatchReply } from './fakeDispatch';
import type { PartnerFixture } from './partnerFixtures';

// The partner app's server (/v1/staff/alerts*, /v1/staff/app/bootstrap) as the web's browser tests meet it. The shapes and the
// refusals are the frozen fixtures of the contract; the checks are made in the server's order (routes/api_partner.php,
// OrderAlertController, AppBootstrap): the store's feature, the permission, the record. Off by default, as in every store.
// Only types are imported, so Playwright can run it without the package's build.

export interface PartnerRequest {
  method: string;
  // /v1/staff/... without the query
  path: string;
  query: Record<string, string>;
}

export interface PartnerPerson extends DispatchPerson {
  role: string;
}

// Where the answer was given
type AckVia = NonNullable<OrderAlertAnswer['ack_via']>;

export interface FakeAlert extends OrderAlert {
  answer: Pick<OrderAlertAnswer, 'acked_at' | 'acked_by' | 'ack_via' | 'ack_reason'>;
}

const UNANSWERED: FakeAlert['answer'] = { acked_at: null, acked_by: null, ack_via: null, ack_reason: null };

export class FakePartner {
  // The store's `partner_app` feature
  on = false;
  alerts: FakeAlert[] = [];
  branches: PartnerBranch[] = [];
  // The order as it is now: an alert is closed once its order moved on. undefined: the test keeps no orders.
  statusOf: (orderUuid: string) => string | undefined = () => undefined;
  private counter = 5000;
  private readonly fixture: (name: string) => PartnerFixture;

  constructor(fixture: (name: string) => PartnerFixture) {
    this.fixture = fixture;
  }

  // --- What a test starts from ----------------------------------------------------------------------------------

  // An alert like the contract's paid order ("Ko'rdim"), changed by `over`
  addAlert(over: Partial<FakeAlert> = {}): FakeAlert {
    const sample = (this.fixture('alerts.list').response.data.alerts as OrderAlert[]).find((alert) => alert.kind === 'seen')!;
    const alert: FakeAlert = { ...sample, id: ++this.counter, started_at: new Date().toISOString(), answer: { ...UNANSWERED }, ...over };
    this.alerts.push(alert);
    return alert;
  }

  // Somebody else answers it, on another screen
  answerBy(alert: FakeAlert, person: { id: number; name: string } | null, via: AckVia = 'partner_app'): void {
    if (alert.answer.acked_at !== null || alert.state === 'void') return;
    alert.answer = { acked_at: new Date().toISOString(), acked_by: person && { id: person.id, name: person.name }, ack_via: via, ack_reason: 'seen' };
    alert.version += 1;
    if (alert.state === 'ringing') alert.state = 'acked';
  }

  // --- Answers ----------------------------------------------------------------------------------------------------

  handle(req: PartnerRequest, person: PartnerPerson, via: AckVia = 'web'): DispatchReply | null {
    const list = req.method === 'GET' && req.path === '/v1/staff/alerts';
    const bootstrap = req.method === 'GET' && req.path === '/v1/staff/app/bootstrap';
    const ack = req.method === 'POST' ? /^\/v1\/staff\/alerts\/([^/]+)\/ack$/.exec(req.path) : null;
    if (!list && !bootstrap && !ack) return null;
    if (!this.on) return this.reply('error.403.partner_app_off');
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
    return this.reply('alerts.list', { alerts, server_time: new Date().toISOString() });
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
