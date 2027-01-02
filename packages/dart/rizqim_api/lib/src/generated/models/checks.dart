// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'staff_trained.dart';
import 'alarm.dart';
import 'stand.dart';
import 'test_order.dart';

part 'checks.g.dart';

@JsonSerializable()
class Checks {
  const Checks({
    required this.staffTrained,
    required this.alarm,
    required this.stand,
    required this.testOrder,
    required this.canOpen,
  });

  factory Checks.fromJson(Map<String, Object?> json) => _$ChecksFromJson(json);

  @JsonKey(name: 'staff_trained')
  final StaffTrained staffTrained;
  final Alarm alarm;
  final Stand stand;
  @JsonKey(name: 'test_order')
  final TestOrder testOrder;
  @JsonKey(name: 'can_open')
  final bool canOpen;

  Map<String, Object?> toJson() => _$ChecksToJson(this);
}
