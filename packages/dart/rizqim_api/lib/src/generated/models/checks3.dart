// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'staff_trained4.dart';
import 'alarm4.dart';
import 'stand4.dart';
import 'test_order4.dart';

part 'checks3.g.dart';

@JsonSerializable()
class Checks3 {
  const Checks3({
    required this.staffTrained,
    required this.alarm,
    required this.stand,
    required this.testOrder,
    required this.canOpen,
  });

  factory Checks3.fromJson(Map<String, Object?> json) =>
      _$Checks3FromJson(json);

  @JsonKey(name: 'staff_trained')
  final StaffTrained4 staffTrained;
  final Alarm4 alarm;
  final Stand4 stand;
  @JsonKey(name: 'test_order')
  final TestOrder4 testOrder;
  @JsonKey(name: 'can_open')
  final bool canOpen;

  Map<String, Object?> toJson() => _$Checks3ToJson(this);
}
