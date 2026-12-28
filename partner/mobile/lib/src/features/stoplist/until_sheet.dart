import 'package:flutter/material.dart';
import 'package:partner_data/partner_data.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import '../../l10n/l10n.dart';
import '../../services.dart';
import '../../shell/store_time.dart';

/// Asks until when [name] is off, by the server's clock; `(null,)`: until it is switched on by hand; `null`: the person
/// changed their mind.
Future<(DateTime?,)?> askUntil(
  BuildContext context, {
  required String name,
  required StoreBranch? branch,
}) => showModalBottomSheet<(DateTime?,)>(
  context: context,
  isScrollControlled: true,
  useSafeArea: true,
  showDragHandle: true,
  builder: (BuildContext context) => _UntilSheet(name: name, branch: branch),
);

class _UntilSheet extends StatelessWidget {
  const _UntilSheet({required this.name, required this.branch});

  final String name;
  final StoreBranch? branch;

  @override
  Widget build(BuildContext context) {
    final AppL10n tr = context.tr;
    final RzColors c = context.rz;
    final PartnerData data = PartnerScope.of(context).data;
    final DateTime now = data.clock.now();
    final DateTime? closes = branch?.hours.closesAfter(now);

    // Counted again at the press: the sheet may have been open for a while
    Widget row(String key, String text, DateTime? Function(DateTime now) at) {
      final DateTime? shown = at(now);
      return ListTile(
        key: Key('until-$key'),
        minTileHeight: 56,
        title: Text(text, style: RzType.headline),
        trailing: shown == null
            ? null
            : Text(
                momentLabel(
                  tr,
                  shown,
                  now: now,
                  timezone: data.session.bootstrap?.timezone ?? 'Asia/Tashkent',
                ),
                style: RzType.headline.copyWith(color: c.fgMuted),
              ),
        onTap: () => Navigator.of(context).pop((at(data.clock.now()),)),
      );
    }

    return SingleChildScrollView(
      padding: const EdgeInsets.only(bottom: 16),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: <Widget>[
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 0, 16, 8),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: <Widget>[
                Semantics(
                  header: true,
                  child: Text(name, style: RzType.title.copyWith(color: c.fg)),
                ),
                const SizedBox(height: 4),
                Text(
                  tr.t('stoplist.until.title'),
                  style: RzType.body.copyWith(color: c.fgMuted),
                ),
              ],
            ),
          ),
          row('manual', tr.t('stoplist.until.manual'), (_) => null),
          for (final int n in const <int>[1, 3])
            row(
              '${n}h',
              tr.t('stoplist.until.hours', <String, Object?>{'n': n}),
              (DateTime now) => now.add(Duration(hours: n)),
            ),
          if (closes != null && closes.isAfter(now))
            row('close', tr.t('stoplist.until.close'), (_) => closes),
        ],
      ),
    );
  }
}
