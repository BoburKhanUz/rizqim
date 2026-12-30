import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:rizqim_api/rizqim_api.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import '../../app_config.dart';
import '../../l10n/l10n.dart';
import '../../services.dart';
import '../../shell/language_choice.dart';
import '../../shell/notice.dart';
import '../../shell/privacy.dart';
import '../../shell/session_controller.dart';
import '../../shell/update_page.dart';
import '../../shell/wait.dart';
import '../field_test/routes.dart';
import 'phone_input.dart';
import 'phone_sign_in.dart';

/// Signing in: the phone number, the code from the SMS, and the store when the number works in several.
///
/// The field and its button stay above the keyboard; the rest scrolls. The language, the version and the field test
/// (docs/COURIER_FIELD_TEST.md: testers have no account) are below.
class LoginPage extends StatefulWidget {
  const LoginPage({super.key});

  @override
  State<LoginPage> createState() => _LoginPageState();
}

class _LoginPageState extends State<LoginPage> {
  final TextEditingController _phone = TextEditingController();
  final TextEditingController _code = TextEditingController();
  PhoneSignInFlow? _flow;

  static const int _codeLength = 6;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_flow != null) return;
    final CourierServices services = CourierScope.of(context);
    _flow = PhoneSignInFlow(
      remote: services.auth.remote,
      account: 'staff',
      fleet: true,
      device: services.session.device.forSignIn,
      onSignedIn: (PhoneSignIn s) => services.session.signedIn(s.session),
      clock: services.clock,
    );
  }

  @override
  void dispose() {
    _flow?.dispose();
    _phone.dispose();
    _code.dispose();
    super.dispose();
  }

  Future<void> _send() async {
    _code.clear();
    await _flow!.sendCode(PhoneInput.full(_phone.text));
  }

  Future<void> _verify() async {
    if (_code.text.length != _codeLength) return;
    await _flow!.verify(_code.text);
    if (mounted && _flow!.problem == SignInProblem.codeWrong) _code.clear();
  }

  @override
  Widget build(BuildContext context) {
    final PhoneSignInFlow flow = _flow!;
    return ListenableBuilder(
      listenable: flow,
      builder: (BuildContext context, Widget? _) {
        final AppOutdatedException? outdated = flow.outdated;
        final bool first =
            flow.step == PhoneSignInStep.phone && outdated == null;
        return PopScope(
          canPop: first,
          onPopInvokedWithResult: (bool didPop, Object? _) {
            if (!didPop) flow.back();
          },
          child: outdated != null
              ? UpdatePage(
                  update: UpdateInfo(
                    url: outdated.url,
                    version: outdated.minimum,
                  ),
                  onRecheck: flow.back,
                )
              : _page(context, flow),
        );
      },
    );
  }

  Widget _page(BuildContext context, PhoneSignInFlow flow) {
    final AppL10n tr = context.tr;
    return Scaffold(
      appBar: AppBar(
        title: Text(tr.t('common.appName')),
        leading: flow.step == PhoneSignInStep.phone
            ? null
            : BackButton(
                key: const Key('login-back'),
                onPressed: flow.busy ? null : flow.back,
              ),
      ),
      body: SafeArea(
        child: SingleChildScrollView(
          padding: const EdgeInsets.fromLTRB(16, 8, 16, 16),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: <Widget>[
              ...switch (flow.step) {
                PhoneSignInStep.phone => _phoneStep(context, flow),
                PhoneSignInStep.code => _codeStep(context, flow),
                PhoneSignInStep.account => _accountStep(context, flow),
              },
              const SizedBox(height: 32),
              const LanguageChoice(),
              const SizedBox(height: 8),
              if (flow.step == PhoneSignInStep.phone)
                TextButton.icon(
                  key: const Key('home-field-test'),
                  style: TextButton.styleFrom(minimumSize: const Size(64, 48)),
                  icon: const Icon(Icons.speed),
                  label: Text(tr.t('fieldTest.title')),
                  onPressed: () =>
                      Navigator.of(context).pushNamed<Object?>(fieldTestRoute),
                ),
              Text(
                tr.t('common.version', <String, Object?>{
                  'version': AppConfig.buildName,
                }),
                textAlign: TextAlign.center,
                style: RzType.caption.copyWith(color: context.rz.fgMuted),
              ),
            ],
          ),
        ),
      ),
    );
  }

  List<Widget> _heading(BuildContext context, String title, String text) =>
      <Widget>[
        Text(title, style: RzType.title.copyWith(color: context.rz.fg)),
        const SizedBox(height: 4),
        Text(text, style: RzType.body.copyWith(color: context.rz.fgMuted)),
        const SizedBox(height: 16),
      ];

  List<Widget> _phoneStep(BuildContext context, PhoneSignInFlow flow) {
    final AppL10n tr = context.tr;
    final bool ended =
        CourierScope.of(context).session.endReason != null &&
        flow.problem == null;
    return <Widget>[
      if (ended) ...<Widget>[
        Notice(
          key: const Key('login-ended'),
          tone: NoticeTone.warning,
          text: tr.t('login.ended'),
        ),
        const SizedBox(height: 16),
      ],
      ..._heading(context, tr.t('login.phone.title'), tr.t('login.phone.text')),
      ..._problem(context, flow),
      TextField(
        key: const Key('login-phone'),
        controller: _phone,
        enabled: !flow.busy,
        keyboardType: TextInputType.phone,
        textInputAction: TextInputAction.done,
        autofillHints: const <String>[AutofillHints.telephoneNumber],
        inputFormatters: const <TextInputFormatter>[PhoneInput()],
        style: RzType.title,
        // the button under the field comes above the keyboard with it
        scrollPadding: const EdgeInsets.fromLTRB(20, 20, 20, 96),
        decoration: InputDecoration(
          labelText: tr.t('login.phone.label'),
          prefixText: '${PhoneInput.countryCode} ',
          prefixStyle: RzType.title.copyWith(color: context.rz.fg),
          border: const OutlineInputBorder(),
        ),
        onChanged: (String _) => flow.clearProblem(),
        onSubmitted: (String _) => unawaited(_send()),
      ),
      const SizedBox(height: 12),
      WaitBuilder(
        left: () => flow.sendWait,
        builder: (BuildContext context, Duration? left) => _submit(
          key: const Key('login-send'),
          flow: flow,
          left: left,
          label: tr.t('login.phone.send'),
          onPressed: _send,
        ),
      ),
      const SizedBox(height: 16),
      const PrivacyConsent(),
    ];
  }

  List<Widget> _codeStep(BuildContext context, PhoneSignInFlow flow) {
    final AppL10n tr = context.tr;
    return <Widget>[
      ..._heading(
        context,
        tr.t('login.code.title'),
        tr.t('login.code.text', <String, Object?>{'phone': _shown(flow)}),
      ),
      ..._problem(context, flow),
      TextField(
        key: const Key('login-code'),
        controller: _code,
        enabled: !flow.busy,
        autofocus: true,
        keyboardType: TextInputType.number,
        textInputAction: TextInputAction.done,
        autofillHints: const <String>[AutofillHints.oneTimeCode],
        inputFormatters: <TextInputFormatter>[
          FilteringTextInputFormatter.digitsOnly,
          LengthLimitingTextInputFormatter(_codeLength),
        ],
        style: RzType.title.copyWith(letterSpacing: 6),
        scrollPadding: const EdgeInsets.fromLTRB(20, 20, 20, 96),
        decoration: InputDecoration(
          labelText: tr.t('login.code.label'),
          border: const OutlineInputBorder(),
        ),
        onChanged: (String text) {
          if (text.isNotEmpty) flow.clearProblem();
          if (text.length == _codeLength) unawaited(_verify());
        },
        onSubmitted: (String _) => unawaited(_verify()),
      ),
      const SizedBox(height: 12),
      WaitBuilder(
        left: () => flow.verifyWait,
        builder: (BuildContext context, Duration? left) => _submit(
          key: const Key('login-verify'),
          flow: flow,
          left: left,
          label: tr.t('login.code.enter'),
          onPressed: _verify,
        ),
      ),
      const SizedBox(height: 4),
      WaitBuilder(
        left: () => flow.sendWait,
        builder: (BuildContext context, Duration? left) => TextButton(
          key: const Key('login-resend'),
          style: TextButton.styleFrom(minimumSize: const Size(64, 48)),
          onPressed: flow.busy || left != null
              ? null
              : () {
                  _code.clear();
                  unawaited(flow.resend());
                },
          child: Text(
            left == null
                ? tr.t('login.code.resend')
                : tr.t('login.code.resendIn', <String, Object?>{
                    'time': waitLabel(left),
                  }),
            textAlign: TextAlign.center,
          ),
        ),
      ),
    ];
  }

  List<Widget> _accountStep(BuildContext context, PhoneSignInFlow flow) {
    final AppL10n tr = context.tr;
    // With a RIZQIM courier among them it is not only a choice of a store
    final String words = flow.accounts.any((PhoneAccount a) => a.store == null)
        ? '.fleet'
        : '';
    return <Widget>[
      ..._heading(
        context,
        tr.t('login.account.title$words'),
        tr.t('login.account.text$words'),
      ),
      ..._problem(context, flow),
      WaitBuilder(
        left: () => flow.verifyWait,
        builder: (BuildContext context, Duration? left) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: <Widget>[
            if (left != null)
              Padding(
                padding: const EdgeInsets.only(bottom: 8),
                child: Text(
                  tr.t('common.wait', <String, Object?>{
                    'time': waitLabel(left),
                  }),
                  style: RzType.headline,
                ),
              ),
            for (final PhoneAccount account in flow.accounts)
              Card(
                margin: const EdgeInsets.only(bottom: 8),
                clipBehavior: Clip.antiAlias,
                child: ListTile(
                  key: Key('login-account-${account.userId}'),
                  minTileHeight: 72,
                  enabled: !flow.busy && left == null,
                  title: Text(
                    account.store?.name ?? _role(tr, account),
                    style: RzType.headline,
                  ),
                  subtitle: account.store == null
                      ? null
                      : Text(
                          <String>[
                            _role(tr, account),
                            ?account.branch?.name,
                          ].where((String s) => s.isNotEmpty).join(' · '),
                        ),
                  trailing: const Icon(Icons.chevron_right),
                  onTap: () => flow.select(account),
                ),
              ),
          ],
        ),
      ),
      if (flow.busy) const LinearProgressIndicator(),
    ];
  }

  /// The role in the app's language; a role this build does not know in the server's words.
  static String _role(AppL10n tr, PhoneAccount account) {
    final String key = 'login.role.${account.role}';
    return tr.has(key) ? tr.t(key) : account.roleLabel;
  }

  Widget _submit({
    required Key key,
    required PhoneSignInFlow flow,
    required Duration? left,
    required String label,
    required VoidCallback onPressed,
  }) => FilledButton(
    key: key,
    onPressed: flow.busy || left != null ? null : onPressed,
    child: flow.busy
        ? const SizedBox.square(
            dimension: 24,
            child: CircularProgressIndicator(strokeWidth: 3),
          )
        : Text(
            left == null
                ? label
                : context.tr.t('common.wait', <String, Object?>{
                    'time': waitLabel(left),
                  }),
            textAlign: TextAlign.center,
          ),
  );

  List<Widget> _problem(BuildContext context, PhoneSignInFlow flow) {
    final SignInProblem? problem = flow.problem;
    if (problem == null) return const <Widget>[];
    final AppL10n tr = context.tr;
    return <Widget>[
      Notice(
        key: const Key('login-problem'),
        tone: switch (problem) {
          SignInProblem.network || SignInProblem.tooMany => NoticeTone.warning,
          _ => NoticeTone.danger,
        },
        text: switch (problem) {
          SignInProblem.phoneInvalid => tr.t('login.phoneInvalid'),
          SignInProblem.tooMany => tr.t('login.tooMany.text'),
          SignInProblem.codeWrong => tr.t('login.codeWrong'),
          SignInProblem.notStaff => tr.t('login.notStaff', <String, Object?>{
            'phone': _shown(flow),
          }),
          SignInProblem.platformAccount => tr.t('login.platformAccount'),
          SignInProblem.blocked => tr.t('login.accountBlocked'),
          SignInProblem.choiceExpired => tr.t('login.choiceExpired'),
          SignInProblem.network => tr.t('common.noConnection.text'),
          SignInProblem.server => tr.t('common.serverFailed'),
        },
      ),
      const SizedBox(height: 16),
    ];
  }

  static String _shown(PhoneSignInFlow flow) =>
      '${PhoneInput.countryCode} ${PhoneInput.format(flow.phone)}';
}
