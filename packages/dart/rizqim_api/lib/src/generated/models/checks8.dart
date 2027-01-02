// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'staff_trained9.dart';
import 'alarm9.dart';
import 'stand9.dart';
import 'test_order9.dart';

part 'checks8.g.dart';

@JsonSerializable()
class Checks8 {
  const Checks8({
    required this.staffTrained,
    required this.alarm,
    required this.stand,
    required this.testOrder,
    required this.canOpen,
  });

  factory Checks8.fromJson(Map<String, Object?> json) =>
      _$Checks8FromJson(json);

  @JsonKey(name: 'staff_trained')
  final StaffTrained9 staffTrained;
  final Alarm9 alarm;
  final Stand9 stand;
  @JsonKey(name: 'test_order')
  final TestOrder9 testOrder;
  @JsonKey(name: 'can_open')
  final bool canOpen;

  Map<String, Object?> toJson() => _$Checks8ToJson(this);
}
