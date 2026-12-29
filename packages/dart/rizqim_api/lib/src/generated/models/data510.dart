// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'entries15.dart';
import 'summary20.dart';

part 'data510.g.dart';

@JsonSerializable()
class Data510 {
  const Data510({
    required this.branchId,
    required this.date,
    required this.entries,
    required this.summary,
  });

  factory Data510.fromJson(Map<String, Object?> json) =>
      _$Data510FromJson(json);

  @JsonKey(name: 'branch_id')
  final int branchId;
  final String date;
  final List<Entries15> entries;
  final Summary20 summary;

  Map<String, Object?> toJson() => _$Data510ToJson(this);
}
