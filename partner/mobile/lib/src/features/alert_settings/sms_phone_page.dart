import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:partner_data/partner_data.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import '../../l10n/l10n.dart';
import '../../services.dart';
import '../../shell/notice.dart';
import '../../shell/wait.dart';
import '../login/phone_input.dart';
import 'sms_phone_flow.dart';
import 'sms_words.dart';

/// Of `smsPhoneRoute`.
@immutable
class SmsPhoneArgs {
  const SmsPhoneArgs({required this.settings, this.branchName});

  /// Those on the screen the person came from.
  final SmsSettings settings;

  /// `null`: there is only one branch.
  final String? branchName;
}

/// What the page gives back when it is left while nobody knows whether the number was saved.
const String smsPhoneUnsure = 'unsure';

/// Adds a number to a branch's alarm SMS: the number, then the code its owner reads out. Closes with the new settings.
class SmsPhonePage extends StatefulWidget {
  const SmsPhonePage(this.args, {super.key});

  final SmsPhoneArgs args;

  @override
  State<SmsPhonePage> createState() => _SmsPhonePageState();
}

class _SmsPhonePageState extends State<SmsPhonePage> {
  final TextEditingController _phone = TextEditingController();
  final TextEditingController _code = TextEditingController();
  late PartnerData _data;
  SmsPhoneFlow? _flow;
  StreamSubscription<void>? _answers;

  static const int _codeLength = 6;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_flow != null) return;
    _data = PartnerScope.of(context).data;
    final SmsPhoneFlow flow = _flow = SmsPhoneFlow(
      _data.smsSettings,
      clock: _data.clock.now,
      branchId: widget.args.settings.branchId,
      before: widget.args.settings,
    )..addListener(_moved);
    // The connection is back: what nobody knew can be asked
    _answers = _data.session.answered.listen((void _) {
      if (flow.unsure) unawaited(flow.check());
    });
  }

  @override
  void dispose() {
    unawaited(_answers?.cancel());
    _flow?.dispose();
    _phone.dispose();
    _code.dispose();
    super.dispose();
  }

  void _moved() {
    final SmsPhoneFlow flow = _flow!;
    if (!mounted || flow.busy) return;
    final SmsSettings? now = flow.done;
    if (now != null) {
      final ModalRoute<Object?>? route = ModalRoute.of(context);
      if (route != null && route.isActive) {
        Navigator.of(context)
          ..popUntil((Route<Object?> r) => r == route)
          ..pop(now);
      }
    } else if (flow.problem == SmsPhoneProblem.codeInvalid ||
        flow.problem == SmsPhoneProblem.codeExpired) {
      _code.clear();
    } else if (flow.error?.isForbidden ?? false) {
      unawaited(_data.refresh());
    }
  }

  String get _typed => PhoneInput.full(_phone.text);

  Future<void> _send() async {
    _code.clear();
    await _flow!.send(_typed);
  }

  Future<void> _resend() async {
    _code.clear();
    await _flow!.resend();
  }

  Future<void> _confirm() async {
    if (_code.text.length == _codeLength) await _flow!.confirm(_code.text);
  }

  @override
  Widget build(BuildContext context) {
    final SmsPhoneFlow flow = _flow!;
    return ListenableBuilder(
      listenable: flow,
      builder: (BuildContext context, Widget? _) => PopScope(
        canPop: flow.step == SmsPhoneStep.phone,
        onPopInvokedWithResult: (bool didPop, Object? _) {
          if (didPop) return;
          // The page under this one has to know that its list may be old
          if (flow.unsure && !flow.busy) {
            Navigator.of(context).pop(smsPhoneUnsure);
          } else {
            flow.back();
          }
        },
        child: Scaffold(
          appBar: AppBar(title: Text(context.tr.t('alertSettings.sms.add'))),
          body: SafeArea(
            child: SingleChildScrollView(
              padding: const EdgeInsets.fromLTRB(16, 8, 16, 16),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: switch (flow.step) {
                  SmsPhoneStep.phone => _phoneStep(context, flow),
                  SmsPhoneStep.code => _codeStep(context, flow),
                },
              ),
            ),
          ),
        ),
      ),
    );
  }

  List<Widget> _phoneStep(BuildContext context, SmsPhoneFlow flow) {
    final AppL10n tr = context.tr;
    return <Widget>[
      if (widget.args.branchName case final String name) ...<Widget>[
        Text(name, style: RzType.headline.copyWith(color: context.rz.fg)),
        const SizedBox(height: 4),
      ],
      _explain(context, tr.t('alertSettings.sms.phone.text')),
      ..._problem(context, flow),
      TextField(
        key: const Key('sms-phone'),
        controller: _phone,
        enabled: !flow.busy,
        autofocus: true,
        keyboardType: TextInputType.phone,
        textInputAction: TextInputAction.done,
        inputFormatters: const <TextInputFormatter>[PhoneInput()],
        style: RzType.title,
        // the button under the field comes above the keyboard with it
        scrollPadding: const EdgeInsets.fromLTRB(20, 20, 20, 96),
        decoration: InputDecoration(
          labelText: tr.t('login.phone.label'),
          prefixText: '${PhoneInput.countryCode} ',
          prefixStyle: RzType.title.copyWith(color: context.rz.fg),
          enabledBorder: _edge(context),
        ),
        onChanged: (String _) => flow.clearProblem(),
        onSubmitted: (String _) => unawaited(_send()),
      ),
      const SizedBox(height: 12),
      _submit(
        key: const Key('sms-send'),
        flow: flow,
        left: () => flow.sendWait,
        label: tr.t('alertSettings.sms.send'),
        onPressed: _send,
      ),
      ListenableBuilder(
        listenable: _phone,
        builder: (BuildContext context, Widget? _) => !flow.mayHaveCode(_typed)
            ? const SizedBox.shrink()
            : Padding(
                padding: const EdgeInsets.only(top: 4),
                child: TextButton(
                  key: const Key('sms-have-code'),
                  style: TextButton.styleFrom(minimumSize: const Size(64, 48)),
                  onPressed: flow.busy
                      ? null
                      : () {
                          _code.clear();
                          flow.enterCode(_typed);
                        },
                  child: Text(
                    tr.t('alertSettings.sms.haveCode'),
                    textAlign: TextAlign.center,
                  ),
                ),
              ),
      ),
    ];
  }

  List<Widget> _codeStep(BuildContext context, SmsPhoneFlow flow) {
    final AppL10n tr = context.tr;
    return <Widget>[
      _explain(
        context,
        tr.t('alertSettings.sms.code.text', <String, Object?>{
          'phone': flow.shown,
        }),
      ),
      ..._problem(context, flow),
      if (flow.problem == SmsPhoneProblem.full)
        FilledButton(
          key: const Key('sms-to-list'),
          onPressed: () => Navigator.of(context).pop(),
          child: Text(
            tr.t('alertSettings.sms.toList'),
            textAlign: TextAlign.center,
          ),
        )
      else if (flow.unsure)
        _submit(
          key: const Key('sms-check'),
          flow: flow,
          left: () => null,
          label: tr.t('common.recheck'),
          onPressed: flow.check,
        )
      else ...<Widget>[
        TextField(
          key: const Key('sms-code'),
          controller: _code,
          enabled: !flow.busy,
          autofocus: true,
          keyboardType: TextInputType.number,
          textInputAction: TextInputAction.done,
          inputFormatters: <TextInputFormatter>[
            FilteringTextInputFormatter.digitsOnly,
            LengthLimitingTextInputFormatter(_codeLength),
          ],
          style: RzType.title.copyWith(letterSpacing: 6),
          scrollPadding: const EdgeInsets.fromLTRB(20, 20, 20, 96),
          decoration: InputDecoration(
            labelText: tr.t('login.code.label'),
            enabledBorder: _edge(context),
          ),
          onChanged: (String text) {
            if (text.isNotEmpty) flow.clearProblem();
            if (text.length == _codeLength) unawaited(_confirm());
          },
          onSubmitted: (String _) => unawaited(_confirm()),
        ),
        const SizedBox(height: 12),
        _submit(
          key: const Key('sms-confirm'),
          flow: flow,
          left: () => flow.verifyWait,
          label: tr.t('alertSettings.sms.confirm'),
          onPressed: _confirm,
        ),
        const SizedBox(height: 4),
        WaitBuilder(
          left: () => flow.sendWait,
          builder: (BuildContext context, Duration? left) => TextButton(
            key: const Key('sms-resend'),
            style: TextButton.styleFrom(minimumSize: const Size(64, 48)),
            onPressed: flow.busy || left != null ? null : _resend,
            child: Text(
              left == null
                  ? tr.t('login.code.resend')
                  : left < const Duration(minutes: 10)
                  ? tr.t('login.code.resendIn', <String, Object?>{
                      'time': waitLabel(left),
                    })
                  : _waitWord(context, left),
              textAlign: TextAlign.center,
            ),
          ),
        ),
      ],
    ];
  }

  Widget _explain(BuildContext context, String text) => Padding(
    padding: const EdgeInsets.only(bottom: 16),
    child: Text(text, style: RzType.body.copyWith(color: context.rz.fgMuted)),
  );

  String _waitWord(BuildContext context, Duration left) => smsWaitWord(
    context.tr,
    left,
    now: _data.clock.now(),
    timezone: _data.session.bootstrap?.timezone ?? 'Asia/Tashkent',
  );

  Widget _submit({
    required Key key,
    required SmsPhoneFlow flow,
    required Duration? Function() left,
    required String label,
    required VoidCallback onPressed,
  }) => WaitBuilder(
    left: left,
    builder: (BuildContext context, Duration? left) => FilledButton(
      key: key,
      onPressed: flow.busy || left != null ? null : onPressed,
      child: flow.busy
          ? const SizedBox.square(
              dimension: 24,
              child: CircularProgressIndicator(strokeWidth: 3),
            )
          : Text(
              left == null ? label : _waitWord(context, left),
              textAlign: TextAlign.center,
            ),
    ),
  );

  List<Widget> _problem(BuildContext context, SmsPhoneFlow flow) {
    final SmsPhoneProblem? problem = flow.problem;
    if (problem == null) return const <Widget>[];
    final AppL10n tr = context.tr;
    return <Widget>[
      Notice(
        key: Key('sms-problem-${problem.name}'),
        tone: switch (problem) {
          SmsPhoneProblem.tooMany ||
          SmsPhoneProblem.sendUnsure ||
          SmsPhoneProblem.notAdded ||
          SmsPhoneProblem.unsure => NoticeTone.warning,
          _ => NoticeTone.danger,
        },
        text: switch (problem) {
          SmsPhoneProblem.phoneInvalid => tr.t('login.phoneInvalid'),
          SmsPhoneProblem.exists => tr.t('reason.phone_exists'),
          SmsPhoneProblem.full when flow.step == SmsPhoneStep.code => tr.t(
            'alertSettings.sms.fullNow',
          ),
          SmsPhoneProblem.full => tr.t('reason.phone_limit'),
          SmsPhoneProblem.smsFailed => tr.t('reason.sms_failed'),
          SmsPhoneProblem.tooMany when flow.sendWait != null => tr.t(
            'alertSettings.sms.tooManyCodes',
          ),
          SmsPhoneProblem.tooMany => tr.t('common.tooMany'),
          SmsPhoneProblem.sendUnsure => tr.t('alertSettings.sms.sendUnsure'),
          SmsPhoneProblem.codeInvalid => tr.t('reason.code_invalid'),
          SmsPhoneProblem.codeExpired => tr.t('reason.code_expired'),
          SmsPhoneProblem.notAdded => tr.t('alertSettings.sms.notAdded'),
          SmsPhoneProblem.unsure => tr.t('alertSettings.sms.unsure'),
          SmsPhoneProblem.other => smsErrorText(tr, flow.error!),
        },
      ),
      const SizedBox(height: 16),
    ];
  }
}

/// The edge of a field nobody is typing in: the theme has none, and on a light page the field would not be seen.
OutlineInputBorder _edge(BuildContext context) => OutlineInputBorder(
  borderRadius: BorderRadius.circular(RzRadius.control),
  borderSide: BorderSide(color: context.rz.fgMuted),
);
