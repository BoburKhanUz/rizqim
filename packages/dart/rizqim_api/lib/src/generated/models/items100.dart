// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'order_alert_clock.dart';
import 'order_alert_priority.dart';

part 'items100.g.dart';

@JsonSerializable()
class Items100 {
  const Items100({
    required this.alertId,
    required this.seq,
    required this.receivedAt,
    required this.clock,
    required this.shown,
    required this.priority,
    required this.dnd,
  });

  factory Items100.fromJson(Map<String, Object?> json) =>
      _$Items100FromJson(json);

  @JsonKey(name: 'alert_id')
  final int alertId;
  final int seq;

  /// ISO 8601 with a zone.
  @JsonKey(name: 'received_at')
  final DateTime receivedAt;

  /// corrected: the server's time, worked out by the phone; phone: its own wall clock, never used for a delay.
  ///
  /// | |.
  /// |---|.
  /// | `corrected` <br/> The server's time, worked out by the phone from an answer's `server_time`: good for the delay of a ring |.
  /// | `phone` <br/> The phone's own wall clock: kept, never used for a delay |.
  final OrderAlertClock clock;

  /// The notification was posted.
  final bool shown;

  /// The priority the push had when it arrived.
  final OrderAlertPriority priority;

  /// "Do not disturb" was on: shown without a sound.
  final bool dnd;

  Map<String, Object?> toJson() => _$Items100ToJson(this);
}
