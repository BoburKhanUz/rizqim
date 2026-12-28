// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'counts6.dart';

part 'data314.g.dart';

@JsonSerializable()
class Data314 {
  const Data314({
    required this.branchId,
    required this.counts,
    required this.nextCursor,
  });

  factory Data314.fromJson(Map<String, Object?> json) =>
      _$Data314FromJson(json);

  @JsonKey(name: 'branch_id')
  final int branchId;
  final List<Counts6> counts;
  @JsonKey(name: 'next_cursor')
  final String? nextCursor;

  Map<String, Object?> toJson() => _$Data314ToJson(this);
}
