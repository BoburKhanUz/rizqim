// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'receipts2.dart';

part 'data338.g.dart';

@JsonSerializable()
class Data338 {
  const Data338({
    required this.branchId,
    required this.seesMoney,
    required this.receipts,
    required this.nextCursor,
  });

  factory Data338.fromJson(Map<String, Object?> json) =>
      _$Data338FromJson(json);

  @JsonKey(name: 'branch_id')
  final int branchId;
  @JsonKey(name: 'sees_money')
  final bool seesMoney;
  final List<Receipts2> receipts;
  @JsonKey(name: 'next_cursor')
  final String? nextCursor;

  Map<String, Object?> toJson() => _$Data338ToJson(this);
}
