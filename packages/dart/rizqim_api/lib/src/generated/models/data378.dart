// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'entries13.dart';
import 'summary16.dart';

part 'data378.g.dart';

@JsonSerializable()
class Data378 {
  const Data378({
    required this.branchId,
    required this.date,
    required this.entries,
    required this.summary,
  });

  factory Data378.fromJson(Map<String, Object?> json) =>
      _$Data378FromJson(json);

  @JsonKey(name: 'branch_id')
  final int branchId;
  final String date;
  final List<Entries13> entries;
  final Summary16 summary;

  Map<String, Object?> toJson() => _$Data378ToJson(this);
}
