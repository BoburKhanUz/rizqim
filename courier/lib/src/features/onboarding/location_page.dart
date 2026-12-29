import 'dart:async';

import 'package:flutter/material.dart';
import 'package:rizqim_ui/rizqim_ui.dart';

import '../../l10n/l10n.dart';
import '../../platform/location_shift.dart';
import 'routes.dart';

/// What the location is read for, in full, right before the system's own question: Google Play asks for exactly this of
/// an app that reads the location while it is not on the screen (platform/PLATFORM_NOTES.md, "Location: what Google
/// Play asks for"). Only "I agree" is a yes; "Not now" and the back button are not. Pops `true` after a yes.
class LocationPage extends StatefulWidget {
  const LocationPage({super.key});

  @override
  State<LocationPage> createState() => _LocationPageState();
}

class _LocationPageState extends State<LocationPage> {
  bool _busy = false;

  Future<void> _close(Future<void> Function() what, {required bool yes}) async {
    if (_busy) return;
    setState(() => _busy = true);
    await what();
    if (!mounted) return;
    Navigator.of(context).pop(yes);
  }

  @override
  Widget build(BuildContext context) {
    final AppL10n tr = context.tr;
    final RzColors c = context.rz;
    final ShiftLocation location = ShiftLocation.of(context);
    Widget point(IconData icon, String key) => Padding(
      padding: const EdgeInsets.only(top: 14),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: <Widget>[
          Icon(icon, color: c.brand, size: 24),
          const SizedBox(width: 12),
          Expanded(child: Text(tr.t(key), style: RzType.body)),
        ],
      ),
    );
    return Scaffold(
      appBar: AppBar(title: Text(tr.t('onboarding.consent.title'))),
      body: SafeArea(
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: <Widget>[
            Expanded(
              child: SingleChildScrollView(
                padding: const EdgeInsets.fromLTRB(16, 16, 16, 16),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: <Widget>[
                    Text(
                      tr.t('onboarding.consent.main'),
                      key: const Key('location-main'),
                      style: RzType.headline,
                    ),
                    point(
                      Icons.storefront_outlined,
                      'onboarding.consent.store',
                    ),
                    point(
                      Icons.person_pin_circle_outlined,
                      'onboarding.consent.customer',
                    ),
                    point(Icons.schedule, 'onboarding.consent.when'),
                    point(Icons.delete_outline, 'onboarding.consent.kept'),
                    point(
                      Icons.info_outline,
                      location.required
                          ? 'onboarding.consent.required'
                          : 'onboarding.consent.without',
                    ),
                    point(
                      Icons.touch_app_outlined,
                      'onboarding.location.dialog',
                    ),
                  ],
                ),
              ),
            ),
            Padding(
              padding: const EdgeInsets.fromLTRB(16, 8, 16, 16),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: 8,
                children: <Widget>[
                  FilledButton(
                    key: const Key('location-agree'),
                    onPressed: _busy
                        ? null
                        : () => unawaited(_close(location.agree, yes: true)),
                    child: Text(
                      tr.t('onboarding.consent.agree'),
                      textAlign: TextAlign.center,
                    ),
                  ),
                  OutlinedButton(
                    key: const Key('location-later'),
                    onPressed: _busy
                        ? null
                        : () => unawaited(_close(location.later, yes: false)),
                    child: Text(
                      tr.t('onboarding.consent.later'),
                      textAlign: TextAlign.center,
                    ),
                  ),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }
}

/// Before a shift starts or comes over from another phone: explains and asks when there is something to ask
/// ([ShiftLocation.shouldAsk]), then says what `shift/start` is told. The answer never stops the start.
Future<bool?> locationForShift(BuildContext context) async {
  final ShiftLocation location = ShiftLocation.of(context);
  if (location.shouldAsk) {
    await Navigator.of(context).pushNamed<Object?>(locationRoute);
  }
  return location.enabled();
}
