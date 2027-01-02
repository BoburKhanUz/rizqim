// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'staff_trained3.dart';
import 'alarm3.dart';
import 'stand3.dart';
import 'test_order3.dart';

part 'data6.g.dart';

@JsonSerializable()
class Data6 {
  const Data6({
    required this.staffTrained,
    required this.alarm,
    required this.stand,
    required this.testOrder,
    required this.canOpen,
  });

  factory Data6.fromJson(Map<String, Object?> json) => _$Data6FromJson(json);

  @JsonKey(name: 'staff_trained')
  final StaffTrained3 staffTrained;
  final Alarm3 alarm;
  final Stand3 stand;
  @JsonKey(name: 'test_order')
  final TestOrder3 testOrder;
  @JsonKey(name: 'can_open')
  final bool canOpen;

  Map<String, Object?> toJson() => _$Data6ToJson(this);
}
