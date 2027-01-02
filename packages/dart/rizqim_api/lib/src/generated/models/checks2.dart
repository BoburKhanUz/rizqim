// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'staff_trained2.dart';
import 'alarm2.dart';
import 'stand2.dart';
import 'test_order2.dart';

part 'checks2.g.dart';

@JsonSerializable()
class Checks2 {
  const Checks2({
    required this.staffTrained,
    required this.alarm,
    required this.stand,
    required this.testOrder,
    required this.canOpen,
  });

  factory Checks2.fromJson(Map<String, Object?> json) =>
      _$Checks2FromJson(json);

  @JsonKey(name: 'staff_trained')
  final StaffTrained2 staffTrained;
  final Alarm2 alarm;
  final Stand2 stand;
  @JsonKey(name: 'test_order')
  final TestOrder2 testOrder;
  @JsonKey(name: 'can_open')
  final bool canOpen;

  Map<String, Object?> toJson() => _$Checks2ToJson(this);
}
