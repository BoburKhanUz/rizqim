// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'batches3.dart';

part 'data91.g.dart';

@JsonSerializable()
class Data91 {
  const Data91({
    required this.branchId,
    required this.batches,
    required this.lastYields,
  });

  factory Data91.fromJson(Map<String, Object?> json) => _$Data91FromJson(json);

  @JsonKey(name: 'branch_id')
  final int branchId;
  final List<Batches3> batches;
  @JsonKey(name: 'last_yields')
  final List<dynamic> lastYields;

  Map<String, Object?> toJson() => _$Data91ToJson(this);
}
