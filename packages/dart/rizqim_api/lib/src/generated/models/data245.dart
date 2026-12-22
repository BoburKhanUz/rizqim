// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'entries3.dart';
import 'summary7.dart';

part 'data245.g.dart';

@JsonSerializable()
class Data245 {
  const Data245({
    required this.branchId,
    required this.from,
    required this.to,
    required this.entries,
    required this.summary,
  });

  factory Data245.fromJson(Map<String, Object?> json) =>
      _$Data245FromJson(json);

  @JsonKey(name: 'branch_id')
  final int branchId;
  final String from;
  final String to;
  final List<Entries3> entries;
  final Summary7 summary;

  Map<String, Object?> toJson() => _$Data245ToJson(this);
}
