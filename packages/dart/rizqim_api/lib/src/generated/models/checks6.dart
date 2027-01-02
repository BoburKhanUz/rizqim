// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'staff_trained7.dart';
import 'alarm7.dart';
import 'stand7.dart';
import 'test_order7.dart';

part 'checks6.g.dart';

@JsonSerializable()
class Checks6 {
  const Checks6({
    required this.staffTrained,
    required this.alarm,
    required this.stand,
    required this.testOrder,
    required this.canOpen,
  });

  factory Checks6.fromJson(Map<String, Object?> json) =>
      _$Checks6FromJson(json);

  @JsonKey(name: 'staff_trained')
  final StaffTrained7 staffTrained;
  final Alarm7 alarm;
  final Stand7 stand;
  @JsonKey(name: 'test_order')
  final TestOrder7 testOrder;
  @JsonKey(name: 'can_open')
  final bool canOpen;

  Map<String, Object?> toJson() => _$Checks6ToJson(this);
}
