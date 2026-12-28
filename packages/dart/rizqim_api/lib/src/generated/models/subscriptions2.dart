// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'order_alert_mode.dart';

part 'subscriptions2.g.dart';

@JsonSerializable()
class Subscriptions2 {
  const Subscriptions2({required this.branchId, required this.mode});

  factory Subscriptions2.fromJson(Map<String, Object?> json) =>
      _$Subscriptions2FromJson(json);

  @JsonKey(name: 'branch_id')
  final int? branchId;
  final OrderAlertMode? mode;

  Map<String, Object?> toJson() => _$Subscriptions2ToJson(this);
}
