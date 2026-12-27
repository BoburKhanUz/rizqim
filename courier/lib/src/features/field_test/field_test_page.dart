import 'package:flutter/material.dart';

import '../../l10n/l10n.dart';
import '../../services.dart';
import 'field_test_controller.dart';
import 'field_test_stats.dart';

/// The field test (docs/PHASE7_PLAN.md 3.1, K0-T): the owner picks a row of the table and a run, starts, walks, and
/// shares the result. Every row is green or red (grey while it cannot be decided yet).
class FieldTestPage extends StatefulWidget {
  const FieldTestPage({super.key});

  @override
  State<FieldTestPage> createState() => _FieldTestPageState();
}

class _FieldTestPageState extends State<FieldTestPage>
    with WidgetsBindingObserver {
  FieldTestController? _controller;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
  }

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    _controller ??= FieldTestController(CourierScope.of(context))..open();
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    // Back from the navigator or from the settings: the numbers moved on meanwhile
    if (state == AppLifecycleState.resumed) _controller?.refresh();
  }

  @override
  void dispose() {
    WidgetsBinding.instance.removeObserver(this);
    _controller?.dispose();
    super.dispose();
  }

  Future<void> _start() async {
    final FieldTestController controller = _controller!;
    if (await controller.needsLocationPermission()) {
      if (!mounted) return;
      final CourierL10n tr = context.tr;
      // The explanation comes before the system dialog (docs/PHASE7_PLAN.md section 4)
      final bool? agreed = await showDialog<bool>(
        context: context,
        builder: (BuildContext context) => AlertDialog(
          title: Text(tr.t('fieldTest.explainTitle')),
          content: Text(tr.t('fieldTest.explainBody')),
          actions: <Widget>[
            TextButton(
              onPressed: () => Navigator.of(context).pop(false),
              child: Text(tr.t('common.cancel')),
            ),
            FilledButton(
              key: const Key('field-test-explain-continue'),
              onPressed: () => Navigator.of(context).pop(true),
              child: Text(tr.t('fieldTest.continue')),
            ),
          ],
        ),
      );
      if (agreed != true) return;
    }
    await controller.start();
  }

  Future<void> _share() async {
    final CourierL10n tr = context.tr;
    final FieldTestController controller = _controller!;
    final ScaffoldMessengerState messenger = ScaffoldMessenger.of(context);
    final bool shared = await controller.share(
      controller.shareText(
        rowLabel: (FieldRowKind kind) => tr.t('fieldTest.row.${kind.name}'),
        scenarioLabel: tr.t('fieldTest.scenario.${controller.scenario.name}'),
        runLabel: tr.t('fieldTest.run.${controller.run}'),
      ),
    );
    if (!shared) {
      messenger.showSnackBar(
        SnackBar(content: Text(tr.t('fieldTest.shareFailed'))),
      );
    }
  }

  @override
  Widget build(BuildContext context) {
    final CourierL10n tr = context.tr;
    final FieldTestController controller = _controller!;
    return Scaffold(
      appBar: AppBar(title: Text(tr.t('fieldTest.title'))),
      body: SafeArea(
        child: ListenableBuilder(
          listenable: controller,
          builder: (BuildContext context, Widget? _) {
            if (!controller.loaded) {
              return const Center(child: CircularProgressIndicator());
            }
            final FieldReport? report = controller.report;
            final ThemeData theme = Theme.of(context);
            return ListView(
              padding: const EdgeInsets.all(16),
              children: <Widget>[
                Text(
                  '${controller.device.name} · Android ${controller.device.release}',
                  style: theme.textTheme.bodySmall,
                ),
                const SizedBox(height: 12),
                DropdownButtonFormField<FieldScenario>(
                  key: const Key('field-test-scenario'),
                  isExpanded: true,
                  initialValue: controller.scenario,
                  decoration: InputDecoration(
                    labelText: tr.t('fieldTest.scenario'),
                  ),
                  items: <DropdownMenuItem<FieldScenario>>[
                    for (final FieldScenario scenario in FieldScenario.values)
                      DropdownMenuItem<FieldScenario>(
                        value: scenario,
                        child: Text(
                          tr.t('fieldTest.scenario.${scenario.name}'),
                          overflow: TextOverflow.ellipsis,
                        ),
                      ),
                  ],
                  onChanged: controller.running
                      ? null
                      : (FieldScenario? scenario) =>
                            controller.choose(scenario: scenario),
                ),
                const SizedBox(height: 12),
                SegmentedButton<int>(
                  key: const Key('field-test-run'),
                  showSelectedIcon: false,
                  segments: <ButtonSegment<int>>[
                    for (final int run in const <int>[1, 2])
                      ButtonSegment<int>(
                        value: run,
                        label: Text(tr.t('fieldTest.run.$run')),
                      ),
                  ],
                  selected: <int>{controller.run},
                  onSelectionChanged: controller.running
                      ? null
                      : (Set<int> chosen) =>
                            controller.choose(run: chosen.first),
                ),
                const SizedBox(height: 12),
                Text(tr.t('fieldTest.hint.${controller.scenario.name}')),
                if (controller.run == 2) ...<Widget>[
                  const SizedBox(height: 8),
                  Text(
                    tr.t('fieldTest.run2Hint'),
                    style: theme.textTheme.bodySmall,
                  ),
                ],
                const SizedBox(height: 16),
                if (controller.running)
                  FilledButton.tonal(
                    key: const Key('field-test-stop'),
                    onPressed: controller.busy ? null : controller.stop,
                    child: Text(tr.t('fieldTest.stop')),
                  )
                else
                  FilledButton(
                    key: const Key('field-test-start'),
                    onPressed: controller.busy ? null : _start,
                    child: Text(tr.t('fieldTest.start')),
                  ),
                const SizedBox(height: 8),
                Text(
                  key: const Key('field-test-state'),
                  _stateText(tr, controller),
                  style: theme.textTheme.bodySmall,
                ),
                if (controller.problem != null) ...<Widget>[
                  const SizedBox(height: 8),
                  Text(
                    key: const Key('field-test-problem'),
                    tr.t('fieldTest.problem.${controller.problem!.name}'),
                    style: TextStyle(color: theme.colorScheme.error),
                  ),
                  if (controller.problem == FieldTestProblem.permissionBlocked)
                    Align(
                      alignment: AlignmentDirectional.centerStart,
                      child: TextButton(
                        onPressed: controller.openAppSettings,
                        child: Text(tr.t('fieldTest.appSettings')),
                      ),
                    ),
                ],
                if (report != null) ...<Widget>[
                  const Divider(height: 32),
                  _ResultBanner(report: report),
                  for (final FieldRow row in report.rows) _RowTile(row: row),
                ],
                const SizedBox(height: 16),
                OutlinedButton.icon(
                  key: const Key('field-test-share'),
                  onPressed: report == null ? null : _share,
                  icon: const Icon(Icons.share),
                  label: Text(tr.t('fieldTest.share')),
                ),
                const SizedBox(height: 8),
                OutlinedButton.icon(
                  key: const Key('field-test-battery'),
                  onPressed: controller.openBatterySettings,
                  icon: const Icon(Icons.battery_saver),
                  label: Text(tr.t('fieldTest.battery')),
                ),
              ],
            );
          },
        ),
      ),
    );
  }

  String _stateText(CourierL10n tr, FieldTestController controller) {
    if (controller.status.running) {
      return tr.t('fieldTest.state.running', <String, Object?>{
        'minutes': controller.report?.measured.inMinutes ?? 0,
        'source': controller.status.source ?? '—',
      });
    }
    if (controller.status.wanted) return tr.t('fieldTest.state.killed');
    return tr.t('fieldTest.state.idle');
  }
}

const Color _green = Color(0xFF2E7D32);
const Color _red = Color(0xFFC62828);

class _ResultBanner extends StatelessWidget {
  const _ResultBanner({required this.report});

  final FieldReport report;

  @override
  Widget build(BuildContext context) {
    final CourierL10n tr = context.tr;
    final (String key, Color? color) = report.passed
        ? ('fieldTest.result.pass', _green)
        : report.failed
        ? ('fieldTest.result.fail', _red)
        : ('fieldTest.result.pending', null);
    return Padding(
      padding: const EdgeInsets.only(bottom: 8),
      child: Text(
        key: const Key('field-test-result'),
        tr.t(key),
        style: Theme.of(context).textTheme.titleLarge?.copyWith(color: color),
      ),
    );
  }
}

class _RowTile extends StatelessWidget {
  const _RowTile({required this.row});

  final FieldRow row;

  @override
  Widget build(BuildContext context) {
    final CourierL10n tr = context.tr;
    final (IconData icon, Color? color) = switch (row.state) {
      RowState.pass => (Icons.check_circle, _green),
      RowState.fail => (Icons.cancel, _red),
      RowState.pending => (Icons.hourglass_empty, null),
    };
    return ListTile(
      key: Key('field-test-row-${row.kind.name}'),
      contentPadding: EdgeInsets.zero,
      leading: Icon(icon, color: color, semanticLabel: row.state.name),
      title: Text(tr.t('fieldTest.row.${row.kind.name}')),
      subtitle: row.limit.isEmpty ? null : Text(row.limit),
      trailing: Text(
        row.value,
        style: Theme.of(context).textTheme.titleMedium?.copyWith(color: color),
      ),
    );
  }
}
