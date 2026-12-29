import 'dart:async';

import 'package:flutter/material.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import '../../l10n/l10n.dart';
import '../../platform/courier_platform.dart';
import '../../platform/location_shift.dart';
import '../../platform/permission_flow.dart';
import '../../shell/notice.dart';
import '../onboarding/routes.dart';

/// The location of the shift on this phone: that it is on, or that it is lost and the one button that repairs it.
/// Nothing in a store that does not follow its couriers.
///
/// [refused]: the store has just refused to start a shift without a location, so what is missing is said here too.
class LocationCard extends StatelessWidget {
  const LocationCard({super.key, this.refused = false});

  final bool refused;

  @override
  Widget build(BuildContext context) {
    final ShiftLocation location = ShiftLocation.of(context);
    return ListenableBuilder(
      listenable: Listenable.merge(<Listenable>[
        location,
        PlatformScope.of(context).permissions,
      ]),
      builder: (BuildContext context, Widget? _) {
        final LocationTrouble? trouble = location.onShift
            ? location.trouble
            : (refused ? location.obstacle : null);
        if (trouble != null) return _trouble(context, location, trouble);
        if (!location.onShift) return const SizedBox.shrink();
        return _on(context, location);
      },
    );
  }

  Widget _on(BuildContext context, ShiftLocation location) {
    final RzColors c = context.rz;
    return Row(
      key: const Key('shift-location-on'),
      crossAxisAlignment: CrossAxisAlignment.start,
      spacing: 10,
      children: <Widget>[
        Icon(
          location.resting
              ? Icons.location_disabled_outlined
              : Icons.location_on_outlined,
          color: c.fgMuted,
          size: 22,
        ),
        Expanded(
          child: Text(
            context.tr.t(
              location.resting ? 'shift.location.resting' : 'shift.location.on',
            ),
            style: RzType.body.copyWith(color: c.fgMuted),
          ),
        ),
      ],
    );
  }

  Widget _trouble(
    BuildContext context,
    ShiftLocation location,
    LocationTrouble trouble,
  ) {
    final AppL10n tr = context.tr;
    final String text = tr.t('shift.location.${trouble.name}');
    // Not lost: never switched on, or on again
    final bool mild =
        trouble == LocationTrouble.consent || trouble == LocationTrouble.killed;
    return Notice(
      key: Key('shift-location-${trouble.name}'),
      tone: mild ? NoticeTone.warning : NoticeTone.danger,
      text: mild ? text : '${tr.t('shift.location.lost')} $text',
      actionKey: const Key('shift-location-fix'),
      actionLabel: tr.t('shift.location.${trouble.name}.fix'),
      onAction: () => unawaited(_fix(context, location, trouble)),
    );
  }

  Future<void> _fix(
    BuildContext context,
    ShiftLocation location,
    LocationTrouble trouble,
  ) async {
    final CourierPlatform platform = PlatformScope.of(context);
    final ScaffoldMessengerState messenger = ScaffoldMessenger.of(context);
    final String failed = context.tr.t('onboarding.settingsFailed');
    var opened = true;
    switch (trouble) {
      // The explanation goes before the system's question every time
      case LocationTrouble.consent || LocationTrouble.permission:
        await Navigator.of(context).pushNamed<Object?>(locationRoute);
      case LocationTrouble.approximate
          when platform.permissions.action(PermissionKind.location) ==
              PermissionAction.ask:
        await Navigator.of(context).pushNamed<Object?>(locationRoute);
      case LocationTrouble.blocked || LocationTrouble.approximate:
        opened = await platform.permissions.openSettings(
          PermissionKind.location,
        );
      case LocationTrouble.off:
        opened = await platform.device.openLocationSettings();
      case LocationTrouble.stopped:
        await location.restart();
      case LocationTrouble.killed:
        await Navigator.of(context).pushNamed<Object?>(phoneRoute);
        location.killedSeen();
    }
    if (!opened) messenger.showSnackBar(SnackBar(content: Text(failed)));
  }
}
