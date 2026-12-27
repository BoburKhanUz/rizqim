import 'package:flutter/material.dart';
import 'package:partner_data/partner_data.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import '../l10n/l10n.dart';
import '../services.dart';
import 'session_builder.dart';

/// The branch whose orders are shown, for a person of several; "all" to begin with. The alarm comes from every branch
/// whatever is chosen, and the list says so.
class BranchPicker extends StatelessWidget {
  const BranchPicker({super.key});

  @override
  Widget build(BuildContext context) => SessionBuilder(
    builder: (BuildContext context, SessionRepository session) {
      final Bootstrap? b = session.bootstrap;
      if (b == null || b.branchId != null || b.branches.length < 2) {
        return const SizedBox.shrink();
      }
      final AppL10n tr = context.tr;
      final RzColors c = context.rz;
      return Material(
        color: c.brandSoft,
        child: Semantics(
          button: true,
          hint: tr.t('common.branch.title'),
          child: InkWell(
            key: const Key('branch-picker'),
            onTap: () => _choose(context, session),
            child: ConstrainedBox(
              constraints: const BoxConstraints(minHeight: 48),
              child: Padding(
                padding: const EdgeInsets.symmetric(
                  horizontal: 16,
                  vertical: 8,
                ),
                child: Row(
                  children: <Widget>[
                    Icon(
                      Icons.storefront_outlined,
                      size: 20,
                      color: c.brandSoftFg,
                    ),
                    const SizedBox(width: 10),
                    Expanded(
                      child: Text(
                        _name(tr, b, session.branchId),
                        style: RzType.headline.copyWith(color: c.brandSoftFg),
                      ),
                    ),
                    Icon(Icons.expand_more, color: c.brandSoftFg),
                  ],
                ),
              ),
            ),
          ),
        ),
      );
    },
  );

  static String _name(AppL10n tr, Bootstrap b, int? id) {
    for (final PartnerBranch x in b.branches) {
      if (x.id == id) return x.name;
    }
    return tr.t('common.branch.all');
  }

  static Future<void> _choose(
    BuildContext context,
    SessionRepository session,
  ) async {
    final (int?,)? chosen = await showModalBottomSheet<(int?,)>(
      context: context,
      isScrollControlled: true,
      useSafeArea: true,
      showDragHandle: true,
      builder: (BuildContext context) => const _BranchSheet(),
    );
    if (chosen == null || !context.mounted) return;
    PartnerScope.of(context).data.session.selectBranch(chosen.$1);
  }
}

class _BranchSheet extends StatelessWidget {
  const _BranchSheet();

  @override
  Widget build(BuildContext context) => SessionBuilder(
    builder: (BuildContext context, SessionRepository session) {
      final AppL10n tr = context.tr;
      final RzColors c = context.rz;
      final Bootstrap? b = session.bootstrap;
      return ListView(
        shrinkWrap: true,
        padding: const EdgeInsets.only(bottom: 16),
        children: <Widget>[
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 0, 16, 8),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: <Widget>[
                Semantics(
                  header: true,
                  child: Text(
                    tr.t('common.branch.title'),
                    style: RzType.title.copyWith(color: c.fg),
                  ),
                ),
                const SizedBox(height: 4),
                Text(
                  tr.t('common.branch.text'),
                  style: RzType.body.copyWith(color: c.fgMuted),
                ),
              ],
            ),
          ),
          _row(context, session, null, tr.t('common.branch.all'), null),
          for (final PartnerBranch x in b?.branches ?? const <PartnerBranch>[])
            _row(
              context,
              session,
              x.id,
              x.name,
              !x.isActive
                  ? tr.t('common.branch.closed')
                  : x.alertReady
                  ? null
                  : tr.t('common.branch.noPhone'),
            ),
        ],
      );
    },
  );

  static Widget _row(
    BuildContext context,
    SessionRepository session,
    int? id,
    String name,
    String? note,
  ) {
    final bool chosen = session.branchId == id;
    return ListTile(
      key: Key('branch-${id ?? 'all'}'),
      minTileHeight: 56,
      selected: chosen,
      title: Text(name, style: RzType.headline),
      subtitle: note == null
          ? null
          : Text(note, style: TextStyle(color: context.rz.danger)),
      trailing: chosen ? const Icon(Icons.check) : null,
      onTap: () => Navigator.of(context).pop((id,)),
    );
  }
}
