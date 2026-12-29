// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'entries5.dart';
import 'summary10.dart';

part 'data337.g.dart';

@JsonSerializable()
class Data337 {
  const Data337({
    required this.branchId,
    required this.from,
    required this.to,
    required this.entries,
    required this.summary,
  });

  factory Data337.fromJson(Map<String, Object?> json) =>
      _$Data337FromJson(json);

  @JsonKey(name: 'branch_id')
  final int branchId;
  final String from;
  final String to;
  final List<Entries5> entries;
  final Summary10 summary;

  Map<String, Object?> toJson() => _$Data337ToJson(this);
}
