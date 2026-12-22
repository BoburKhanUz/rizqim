// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'totals4.dart';
import 'by_day.dart';
import 'by_staff2.dart';
import 'staff.dart';

part 'data193.g.dart';

@JsonSerializable()
class Data193 {
  const Data193({
    required this.branchId,
    required this.from,
    required this.to,
    required this.totals,
    required this.byDay,
    required this.byStaff,
    required this.undistributed,
    required this.staff,
  });

  factory Data193.fromJson(Map<String, Object?> json) =>
      _$Data193FromJson(json);

  @JsonKey(name: 'branch_id')
  final int branchId;
  final String from;
  final String to;
  final Totals4 totals;
  @JsonKey(name: 'by_day')
  final List<ByDay> byDay;
  @JsonKey(name: 'by_staff')
  final List<ByStaff2> byStaff;
  final String undistributed;
  final List<Staff> staff;

  Map<String, Object?> toJson() => _$Data193ToJson(this);
}
