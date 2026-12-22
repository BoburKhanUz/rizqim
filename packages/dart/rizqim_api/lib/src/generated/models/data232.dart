// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'data232.g.dart';

@JsonSerializable()
class Data232 {
  const Data232({
    required this.branchId,
    required this.weekendDays,
    required this.holidays,
  });

  factory Data232.fromJson(Map<String, Object?> json) =>
      _$Data232FromJson(json);

  @JsonKey(name: 'branch_id')
  final int branchId;
  @JsonKey(name: 'weekend_days')
  final List<int> weekendDays;
  final List<String> holidays;

  Map<String, Object?> toJson() => _$Data232ToJson(this);
}
