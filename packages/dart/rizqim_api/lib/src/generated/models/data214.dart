// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'data214.g.dart';

@JsonSerializable()
class Data214 {
  const Data214({
    required this.branchId,
    required this.weekendDays,
    required this.holidays,
  });

  factory Data214.fromJson(Map<String, Object?> json) =>
      _$Data214FromJson(json);

  @JsonKey(name: 'branch_id')
  final int branchId;
  @JsonKey(name: 'weekend_days')
  final List<int> weekendDays;
  final List<String> holidays;

  Map<String, Object?> toJson() => _$Data214ToJson(this);
}
