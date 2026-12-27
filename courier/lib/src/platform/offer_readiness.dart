import 'device_settings.dart';
import 'notifications.dart';

/// Why an offer could not be heard on this phone. Each one has a system page that repairs it ([OfferGate.openFix]).
enum OfferProblem {
  /// Notifications are off for the whole app (never allowed, or switched off).
  notificationsOff,

  /// The ringing channel does not exist and could not be created.
  channelMissing,

  /// The person blocked the ringing channel.
  channelOff,

  /// The channel was lowered below the level that makes a sound.
  channelQuiet,

  /// The channel's sound was taken away.
  channelSilent,
}

/// What may make an offer hard to hear, but is the person's to decide and changes at any moment.
enum OfferWarning { doNotDisturb, alarmVolumeZero, pushOff }

/// Whether an offer can be heard on this phone, as far as the phone can be read.
class OfferReadiness {
  const OfferReadiness({
    required this.notificationsEnabled,
    this.problems = const <OfferProblem>[],
    this.warnings = const <OfferWarning>{},
  });

  /// What the server is told when a shift starts: `true` the ringing channel can ring, `false` it cannot, `null`
  /// the phone could not be read (the field is then left out, and the server does not refuse).
  final bool? notificationsEnabled;
  final List<OfferProblem> problems;
  final Set<OfferWarning> warnings;

  /// The part of the shift-start request this answer makes: `{notifications_enabled: bool}` or nothing.
  Map<String, Object?> toRequestField() => notificationsEnabled == null
      ? const <String, Object?>{}
      : <String, Object?>{'notifications_enabled': notificationsEnabled};
}

/// What the shift screen does with an [OfferReadiness].
enum ShiftStartVerdict {
  allow,

  /// The shift may start; the person is told what is wrong first.
  warn,

  /// The shift does not start until the problem is repaired.
  refuse,
}

/// The rule of the plan: where the store offers deliveries ([offerMode] `offer`) a shift does not start while the
/// ringing channel cannot ring; where it assigns them, that is a warning. A phone that cannot be read is let
/// through, as the server does.
ShiftStartVerdict shiftStartVerdict({
  required String offerMode,
  required OfferReadiness readiness,
}) {
  if (readiness.notificationsEnabled == false) {
    return offerMode == 'offer'
        ? ShiftStartVerdict.refuse
        : ShiftStartVerdict.warn;
  }
  return readiness.warnings.isEmpty
      ? ShiftStartVerdict.allow
      : ShiftStartVerdict.warn;
}

/// Reads whether the ringing channel [channelId] can really ring: notifications on for the app, the channel
/// there, not blocked, not lowered, with its sound.
class OfferGate {
  OfferGate({
    required this._notifications,
    required this._device,
    required this.channelId,
    required this._pushEnabled,
    this._createChannels,
  });

  final AppNotifications _notifications;
  final DeviceSettings _device;
  final bool Function() _pushEnabled;

  /// Creates the app's channels: used when the ringing one is not there yet (the check came before the app's start
  /// was done, or that start failed). No system page could repair a channel that does not exist.
  final Future<void> Function()? _createChannels;
  final String channelId;

  /// `IMPORTANCE_DEFAULT`: the lowest level at which a notification makes a sound.
  static const int audibleImportance = 3;

  Future<OfferReadiness> check() async {
    final Set<OfferWarning> warnings = <OfferWarning>{};
    try {
      final SoundState sound = await _device.soundState();
      if (sound.doNotDisturb) warnings.add(OfferWarning.doNotDisturb);
      if (sound.alarmSilent) warnings.add(OfferWarning.alarmVolumeZero);
    } on Object {
      // unknown: no warning
    }
    if (!_pushEnabled()) warnings.add(OfferWarning.pushOff);

    final bool? enabled;
    ChannelState? channel;
    try {
      enabled = await _notifications.enabled();
      channel = await _notifications.channel(channelId);
      if (channel == null && _createChannels != null) {
        await _createChannels();
        channel = await _notifications.channel(channelId);
      }
    } on Object {
      return OfferReadiness(notificationsEnabled: null, warnings: warnings);
    }
    if (enabled == null) {
      return OfferReadiness(notificationsEnabled: null, warnings: warnings);
    }
    final List<OfferProblem> problems = <OfferProblem>[];
    if (!enabled) {
      problems.add(OfferProblem.notificationsOff);
    } else if (channel == null) {
      problems.add(OfferProblem.channelMissing);
    } else if (channel.importance <= 0) {
      problems.add(OfferProblem.channelOff);
    } else if (channel.importance < audibleImportance) {
      problems.add(OfferProblem.channelQuiet);
    } else if (!channel.hasSound) {
      problems.add(OfferProblem.channelSilent);
    }
    return OfferReadiness(
      notificationsEnabled: problems.isEmpty,
      problems: problems,
      warnings: warnings,
    );
  }

  /// Opens the system page where [problem] is repaired: the channel's own page, or the app's notification page.
  Future<bool> openFix(OfferProblem problem) => switch (problem) {
    OfferProblem.notificationsOff ||
    OfferProblem.channelMissing => _device.openNotificationSettings(),
    _ => _device.openNotificationSettings(channelId: channelId),
  };
}
