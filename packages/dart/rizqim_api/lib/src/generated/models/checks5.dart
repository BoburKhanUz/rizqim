// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'staff_trained6.dart';
import 'alarm6.dart';
import 'stand6.dart';
import 'test_order6.dart';

part 'checks5.g.dart';

@JsonSerializable()
class Checks5 {
  const Checks5({
    required this.staffTrained,
    required this.alarm,
    required this.stand,
    required this.testOrder,
    required this.canOpen,
  });

  factory Checks5.fromJson(Map<String, Object?> json) =>
      _$Checks5FromJson(json);

  @JsonKey(name: 'staff_trained')
  final StaffTrained6 staffTrained;
  final Alarm6 alarm;
  final Stand6 stand;
  @JsonKey(name: 'test_order')
  final TestOrder6 testOrder;
  @JsonKey(name: 'can_open')
  final bool canOpen;

  Map<String, Object?> toJson() => _$Checks5ToJson(this);
}
