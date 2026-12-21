// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'entries13.dart';
import 'summary17.dart';

part 'data383.g.dart';

@JsonSerializable()
class Data383 {
  const Data383({
    required this.branchId,
    required this.date,
    required this.entries,
    required this.summary,
  });

  factory Data383.fromJson(Map<String, Object?> json) =>
      _$Data383FromJson(json);

  @JsonKey(name: 'branch_id')
  final int branchId;
  final String date;
  final List<Entries13> entries;
  final Summary17 summary;

  Map<String, Object?> toJson() => _$Data383ToJson(this);
}
