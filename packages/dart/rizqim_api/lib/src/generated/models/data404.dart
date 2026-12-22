// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'entries13.dart';
import 'summary19.dart';

part 'data404.g.dart';

@JsonSerializable()
class Data404 {
  const Data404({
    required this.branchId,
    required this.date,
    required this.entries,
    required this.summary,
  });

  factory Data404.fromJson(Map<String, Object?> json) =>
      _$Data404FromJson(json);

  @JsonKey(name: 'branch_id')
  final int branchId;
  final String date;
  final List<Entries13> entries;
  final Summary19 summary;

  Map<String, Object?> toJson() => _$Data404ToJson(this);
}
