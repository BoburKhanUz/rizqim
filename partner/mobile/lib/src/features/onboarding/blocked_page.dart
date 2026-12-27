import 'dart:async';

import 'package:flutter/material.dart';

import '../../l10n/l10n.dart';
import '../../platform/alert_platform.dart';
import '../../services.dart';
import '../../shell/message_page.dart';
import '../alert/alarm_controller.dart';
import 'turn_on.dart';

/// Stands over the app while no order can ring on this phone: notifications are refused, or the alarm's channel was
/// switched off, lowered or lost its sound. The way on without the alarm is the last button and says what it means.
class BlockedPage extends StatelessWidget {
  const BlockedPage({super.key, required this.controller});

  final AlarmController controller;

  @override
  Widget build(BuildContext context) {
    final AppL10n tr = context.tr;
    final AlertStatus status = controller.desk.status;
    return MessagePage(
      key: const Key('alarm-blocked'),
      icon: Icons.notifications_off_outlined,
      title: tr.t('onboarding.blocked.title'),
      text: tr.t(
        status.notificationsEnabled
            ? 'onboarding.blocked.channel'
            : 'onboarding.blocked.permission',
      ),
      primary: MessageAction(
        key: const Key('alarm-blocked-fix'),
        label: tr.t('onboarding.turnOn'),
        onPressed: () => unawaited(
          turnAlarmOn(PartnerScope.of(context).alerts, controller.desk),
        ),
      ),
      tertiary: MessageAction(
        key: const Key('alarm-blocked-go-on'),
        label: tr.t('onboarding.blocked.goOn'),
        onPressed: controller.goOnBlocked,
      ),
    );
  }
}
