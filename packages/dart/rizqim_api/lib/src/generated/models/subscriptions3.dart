// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'order_alert_mode.dart';

part 'subscriptions3.g.dart';

@JsonSerializable()
class Subscriptions3 {
  const Subscriptions3({required this.branchId, required this.mode});

  factory Subscriptions3.fromJson(Map<String, Object?> json) =>
      _$Subscriptions3FromJson(json);

  /// null: every branch without a row of its own.
  @JsonKey(name: 'branch_id')
  final int? branchId;

  /// null: the default of the role.
  ///
  /// | |.
  /// |---|.
  /// | `ring` <br/> From the first ring |.
  /// | `escalation` <br/> From the second step (90 s without an answer) |.
  /// | `off` <br/>  |.
  final OrderAlertMode? mode;

  Map<String, Object?> toJson() => _$Subscriptions3ToJson(this);
}
