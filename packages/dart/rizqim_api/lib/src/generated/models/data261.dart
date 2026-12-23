// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'counts6.dart';

part 'data261.g.dart';

@JsonSerializable()
class Data261 {
  const Data261({
    required this.branchId,
    required this.counts,
    required this.nextCursor,
  });

  factory Data261.fromJson(Map<String, Object?> json) =>
      _$Data261FromJson(json);

  @JsonKey(name: 'branch_id')
  final int branchId;
  final List<Counts6> counts;
  @JsonKey(name: 'next_cursor')
  final String? nextCursor;

  Map<String, Object?> toJson() => _$Data261ToJson(this);
}
