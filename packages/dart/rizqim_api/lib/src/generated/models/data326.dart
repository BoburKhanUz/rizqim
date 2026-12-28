// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'purchases.dart';

part 'data326.g.dart';

@JsonSerializable()
class Data326 {
  const Data326({
    required this.branchId,
    required this.seesMoney,
    required this.from,
    required this.to,
    required this.purchases,
  });

  factory Data326.fromJson(Map<String, Object?> json) =>
      _$Data326FromJson(json);

  @JsonKey(name: 'branch_id')
  final int branchId;
  @JsonKey(name: 'sees_money')
  final bool seesMoney;
  final String from;
  final String to;
  final List<Purchases> purchases;

  Map<String, Object?> toJson() => _$Data326ToJson(this);
}
