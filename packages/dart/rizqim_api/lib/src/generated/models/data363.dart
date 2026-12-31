// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'receipts2.dart';

part 'data363.g.dart';

@JsonSerializable()
class Data363 {
  const Data363({
    required this.branchId,
    required this.seesMoney,
    required this.receipts,
    required this.nextCursor,
  });

  factory Data363.fromJson(Map<String, Object?> json) =>
      _$Data363FromJson(json);

  @JsonKey(name: 'branch_id')
  final int branchId;
  @JsonKey(name: 'sees_money')
  final bool seesMoney;
  final List<Receipts2> receipts;
  @JsonKey(name: 'next_cursor')
  final String? nextCursor;

  Map<String, Object?> toJson() => _$Data363ToJson(this);
}
