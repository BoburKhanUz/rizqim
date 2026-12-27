// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'accounts3.dart';

part 'data390.g.dart';

@JsonSerializable()
class Data390 {
  const Data390({
    required this.totalDebt,
    required this.count,
    required this.accounts,
  });

  factory Data390.fromJson(Map<String, Object?> json) =>
      _$Data390FromJson(json);

  @JsonKey(name: 'total_debt')
  final String totalDebt;
  final int count;
  final List<Accounts3> accounts;

  Map<String, Object?> toJson() => _$Data390ToJson(this);
}
