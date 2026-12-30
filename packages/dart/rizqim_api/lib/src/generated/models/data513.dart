// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'entries15.dart';
import 'summary20.dart';

part 'data513.g.dart';

@JsonSerializable()
class Data513 {
  const Data513({
    required this.branchId,
    required this.date,
    required this.entries,
    required this.summary,
  });

  factory Data513.fromJson(Map<String, Object?> json) =>
      _$Data513FromJson(json);

  @JsonKey(name: 'branch_id')
  final int branchId;
  final String date;
  final List<Entries15> entries;
  final Summary20 summary;

  Map<String, Object?> toJson() => _$Data513ToJson(this);
}
