// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'staff_trained8.dart';
import 'alarm8.dart';
import 'stand8.dart';
import 'test_order8.dart';

part 'checks7.g.dart';

@JsonSerializable()
class Checks7 {
  const Checks7({
    required this.staffTrained,
    required this.alarm,
    required this.stand,
    required this.testOrder,
    required this.canOpen,
  });

  factory Checks7.fromJson(Map<String, Object?> json) =>
      _$Checks7FromJson(json);

  @JsonKey(name: 'staff_trained')
  final StaffTrained8 staffTrained;
  final Alarm8 alarm;
  final Stand8 stand;
  @JsonKey(name: 'test_order')
  final TestOrder8 testOrder;
  @JsonKey(name: 'can_open')
  final bool canOpen;

  Map<String, Object?> toJson() => _$Checks7ToJson(this);
}
