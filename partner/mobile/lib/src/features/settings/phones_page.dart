import 'dart:async';

import 'package:flutter/material.dart';
import 'package:partner_data/partner_data.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import '../../l10n/l10n.dart';
import '../../services.dart';
import '../../shell/error_text.dart';
import '../../shell/load_view.dart';
import '../../shell/notice.dart';
import '../../shell/store_time.dart';

/// The phones (and other devices) the person is signed in on: another one is signed out from here, a lost or a given
/// away one above all.
class PhonesPage extends StatelessWidget {
  const PhonesPage({super.key});

  @override
  Widget build(BuildContext context) {
    final AppL10n tr = context.tr;
    final PartnerData data = PartnerScope.of(context).data;
    return Scaffold(
      appBar: AppBar(title: Text(tr.t('settings.phones.title'))),
      body: SafeArea(
        child: LoadView<List<PartnerPhone>>(
          load: () async {
            final List<PartnerPhone> all = await data.devices.list();
            // This one first
            return <PartnerPhone>[
              ...all.where((PartnerPhone p) => p.isThis),
              ...all.where((PartnerPhone p) => !p.isThis),
            ];
          },
          builder:
              (
                BuildContext context,
                List<PartnerPhone> phones,
                LoadViewState<List<PartnerPhone>> view,
              ) => <Widget>[
                Text(
                  tr.t('settings.phones.text'),
                  style: RzType.body.copyWith(color: context.rz.fgMuted),
                ),
                const SizedBox(height: 12),
                for (final PartnerPhone phone in phones)
                  _Phone(phone, onRemoved: view.reload),
                if (phones.where((PartnerPhone p) => !p.isThis).isEmpty)
                  Padding(
                    padding: const EdgeInsets.only(top: 8),
                    child: Notice(
                      key: const Key('phones-only-this'),
                      text: tr.t('settings.phones.onlyThis'),
                    ),
                  ),
              ],
        ),
      ),
    );
  }
}

class _Phone extends StatefulWidget {
  const _Phone(this.phone, {required this.onRemoved});

  final PartnerPhone phone;
  final Future<void> Function() onRemoved;

  @override
  State<_Phone> createState() => _PhoneState();
}

class _PhoneState extends State<_Phone> {
  bool _busy = false;

  Future<void> _remove() async {
    final AppL10n tr = context.tr;
    final PartnerData data = PartnerScope.of(context).data;
    final bool? sure = await showDialog<bool>(
      context: context,
      builder: (BuildContext context) => AlertDialog(
        scrollable: true,
        title: Text(tr.t('settings.phones.remove.ask')),
        content: Text(
          tr.t('settings.phones.remove.text', <String, Object?>{
            'name': _name(tr),
          }),
        ),
        actions: <Widget>[
          TextButton(
            key: const Key('phone-remove-cancel'),
            onPressed: () => Navigator.of(context).pop(false),
            style: TextButton.styleFrom(minimumSize: const Size(64, 48)),
            child: Text(tr.t('common.cancel')),
          ),
          FilledButton(
            key: const Key('phone-remove-yes'),
            onPressed: () => Navigator.of(context).pop(true),
            child: Text(tr.t('settings.phones.remove')),
          ),
        ],
      ),
    );
    if (sure != true || !mounted) return;
    setState(() => _busy = true);
    try {
      await data.devices.remove(widget.phone.uuid);
      // Who hears which branch may be different now
      unawaited(data.refresh());
      await widget.onRemoved();
    } on PartnerException catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context)
            .showSnackBar(SnackBar(content: Text(errorText(tr, e))));
      }
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  String _name(AppL10n tr) => widget.phone.name.isEmpty
      ? tr.t('settings.phones.unnamed')
      : widget.phone.name;

  @override
  Widget build(BuildContext context) {
    final AppL10n tr = context.tr;
    final RzColors c = context.rz;
    final PartnerPhone phone = widget.phone;
    final PartnerData data = PartnerScope.of(context).data;
    final DateTime? seen = phone.lastSeenAt;
    final bool app = phone.type == 'partner_mobile';
    final TextStyle muted = RzType.body.copyWith(color: c.fgMuted);
    return Card(
      key: Key('phone-${phone.uuid}'),
      margin: const EdgeInsets.only(bottom: 8),
      child: Padding(
        padding: const EdgeInsets.fromLTRB(16, 12, 16, 12),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: <Widget>[
            Text(_name(tr), style: RzType.headline.copyWith(color: c.fg)),
            if (phone.isThis)
              Text(
                tr.t('settings.phones.this'),
                style: RzType.body.copyWith(color: c.success),
              ),
            if (!app) Text(tr.t('settings.phones.otherApp'), style: muted),
            if (app)
              Text(
                tr.t(
                  phone.hasPushToken
                      ? 'settings.phones.hears'
                      : 'settings.phones.deaf',
                ),
                style: phone.hasPushToken
                    ? muted
                    : RzType.body.copyWith(color: c.danger),
              ),
            if (seen != null && !phone.isThis)
              Text(
                tr.t('settings.phones.seen', <String, Object?>{
                  'time': momentLabel(
                    tr,
                    seen,
                    now: data.clock.now(),
                    timezone:
                        data.session.bootstrap?.timezone ?? 'Asia/Tashkent',
                  ),
                }),
                style: muted,
              ),
            if (!phone.isThis)
              Align(
                alignment: AlignmentDirectional.centerEnd,
                child: TextButton.icon(
                  key: Key('phone-remove-${phone.uuid}'),
                  style: TextButton.styleFrom(
                    minimumSize: const Size(64, 48),
                    foregroundColor: c.danger,
                  ),
                  onPressed: _busy ? null : () => unawaited(_remove()),
                  icon: const Icon(Icons.logout),
                  label: Text(tr.t('settings.phones.remove')),
                ),
              ),
          ],
        ),
      ),
    );
  }
}
