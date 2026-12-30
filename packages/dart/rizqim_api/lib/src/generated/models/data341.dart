// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'writeoffs2.dart';

part 'data341.g.dart';

@JsonSerializable()
class Data341 {
  const Data341({
    required this.branchId,
    required this.seesMoney,
    required this.writeoffs,
    required this.nextCursor,
  });

  factory Data341.fromJson(Map<String, Object?> json) =>
      _$Data341FromJson(json);

  @JsonKey(name: 'branch_id')
  final int branchId;
  @JsonKey(name: 'sees_money')
  final bool seesMoney;
  final List<Writeoffs2> writeoffs;
  @JsonKey(name: 'next_cursor')
  final String? nextCursor;

  Map<String, Object?> toJson() => _$Data341ToJson(this);
}
