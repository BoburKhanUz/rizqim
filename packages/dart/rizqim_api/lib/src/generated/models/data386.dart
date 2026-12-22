// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'entries13.dart';
import 'summary17.dart';

part 'data386.g.dart';

@JsonSerializable()
class Data386 {
  const Data386({
    required this.branchId,
    required this.date,
    required this.entries,
    required this.summary,
  });

  factory Data386.fromJson(Map<String, Object?> json) =>
      _$Data386FromJson(json);

  @JsonKey(name: 'branch_id')
  final int branchId;
  final String date;
  final List<Entries13> entries;
  final Summary17 summary;

  Map<String, Object?> toJson() => _$Data386ToJson(this);
}
