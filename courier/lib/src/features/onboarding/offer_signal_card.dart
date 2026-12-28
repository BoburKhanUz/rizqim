import 'package:flutter/material.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import '../../l10n/l10n.dart';
import '../../platform/offer_readiness.dart';

/// Says why an offer may not be heard on this phone, with the way to the system page that repairs it. Used by the
/// permission screens and by the shift screen (before `POST /courier/shift/start`).
class OfferSignalCard extends StatelessWidget {
  const OfferSignalCard({
    super.key,
    required this.readiness,
    required this.onFix,
  });

  final OfferReadiness readiness;

  /// Opens the page of a problem: `platform.offers.openFix(problem)`.
  final ValueChanged<OfferProblem> onFix;

  /// There is something to say.
  static bool needed(OfferReadiness readiness) =>
      readiness.problems.isNotEmpty || readiness.warnings.isNotEmpty;

  @override
  Widget build(BuildContext context) {
    final AppL10n tr = context.tr;
    final RzColors c = context.rz;
    final bool cannotRing = readiness.problems.isNotEmpty;
    final Color back = cannotRing ? c.dangerSoft : c.warningSoft;
    final Color front = cannotRing ? c.dangerSoftFg : c.warningSoftFg;
    return DecoratedBox(
      decoration: BoxDecoration(
        color: back,
        borderRadius: BorderRadius.circular(RzRadius.card),
      ),
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: <Widget>[
            Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: <Widget>[
                Icon(Icons.volume_off_outlined, color: front),
                const SizedBox(width: 12),
                Expanded(
                  child: Text(
                    tr.t('onboarding.signal.title'),
                    style: RzType.headline.copyWith(color: front),
                  ),
                ),
              ],
            ),
            for (final String name in <String>[
              for (final OfferProblem problem in readiness.problems)
                problem.name,
              for (final OfferWarning warning in readiness.warnings)
                warning.name,
            ]) ...<Widget>[
              const SizedBox(height: 8),
              Text(
                tr.t('onboarding.signal.$name'),
                key: Key('onboarding-signal-$name'),
                style: RzType.body.copyWith(color: front),
              ),
            ],
            // a missing channel has no page of its own to open
            if (cannotRing &&
                readiness.problems.first !=
                    OfferProblem.channelMissing) ...<Widget>[
              const SizedBox(height: 12),
              FilledButton(
                key: const Key('onboarding-signal-fix'),
                onPressed: () => onFix(readiness.problems.first),
                child: Text(
                  tr.t(
                    readiness.problems.first == OfferProblem.notificationsOff
                        ? 'onboarding.settings'
                        : 'onboarding.signal.fix',
                  ),
                  textAlign: TextAlign.center,
                ),
              ),
            ],
          ],
        ),
      ),
    );
  }
}
