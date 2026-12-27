// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'movements.dart';

part 'data276.g.dart';

@JsonSerializable()
class Data276 {
  const Data276({
    required this.branchId,
    required this.seesMoney,
    required this.movements,
    required this.nextCursor,
  });

  factory Data276.fromJson(Map<String, Object?> json) =>
      _$Data276FromJson(json);

  @JsonKey(name: 'branch_id')
  final int branchId;
  @JsonKey(name: 'sees_money')
  final bool seesMoney;
  final List<Movements> movements;
  @JsonKey(name: 'next_cursor')
  final String? nextCursor;

  Map<String, Object?> toJson() => _$Data276ToJson(this);
}
