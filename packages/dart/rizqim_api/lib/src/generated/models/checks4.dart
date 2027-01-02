// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'staff_trained5.dart';
import 'alarm5.dart';
import 'stand5.dart';
import 'test_order5.dart';

part 'checks4.g.dart';

@JsonSerializable()
class Checks4 {
  const Checks4({
    required this.staffTrained,
    required this.alarm,
    required this.stand,
    required this.testOrder,
    required this.canOpen,
  });

  factory Checks4.fromJson(Map<String, Object?> json) =>
      _$Checks4FromJson(json);

  @JsonKey(name: 'staff_trained')
  final StaffTrained5 staffTrained;
  final Alarm5 alarm;
  final Stand5 stand;
  @JsonKey(name: 'test_order')
  final TestOrder5 testOrder;
  @JsonKey(name: 'can_open')
  final bool canOpen;

  Map<String, Object?> toJson() => _$Checks4ToJson(this);
}
