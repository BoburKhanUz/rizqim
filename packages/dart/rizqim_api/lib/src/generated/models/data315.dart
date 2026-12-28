// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'balances.dart';
import 'summary9.dart';

part 'data315.g.dart';

@JsonSerializable()
class Data315 {
  const Data315({
    required this.branchId,
    required this.seesMoney,
    required this.balances,
    required this.summary,
  });

  factory Data315.fromJson(Map<String, Object?> json) =>
      _$Data315FromJson(json);

  @JsonKey(name: 'branch_id')
  final int branchId;
  @JsonKey(name: 'sees_money')
  final bool seesMoney;
  final List<Balances> balances;
  final Summary9 summary;

  Map<String, Object?> toJson() => _$Data315ToJson(this);
}
