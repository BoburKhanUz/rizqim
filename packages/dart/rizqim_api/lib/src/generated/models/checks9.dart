// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'staff_trained10.dart';
import 'alarm10.dart';
import 'stand10.dart';
import 'test_order10.dart';

part 'checks9.g.dart';

@JsonSerializable()
class Checks9 {
  const Checks9({
    required this.staffTrained,
    required this.alarm,
    required this.stand,
    required this.testOrder,
    required this.canOpen,
  });

  factory Checks9.fromJson(Map<String, Object?> json) =>
      _$Checks9FromJson(json);

  @JsonKey(name: 'staff_trained')
  final StaffTrained10 staffTrained;
  final Alarm10 alarm;
  final Stand10 stand;
  @JsonKey(name: 'test_order')
  final TestOrder10 testOrder;
  @JsonKey(name: 'can_open')
  final bool canOpen;

  Map<String, Object?> toJson() => _$Checks9ToJson(this);
}
