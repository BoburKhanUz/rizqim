// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'account2.dart';
import 'entries12.dart';

part 'data469.g.dart';

@JsonSerializable()
class Data469 {
  const Data469({required this.account, required this.entries});

  factory Data469.fromJson(Map<String, Object?> json) =>
      _$Data469FromJson(json);

  final Account2 account;
  final List<Entries12> entries;

  Map<String, Object?> toJson() => _$Data469ToJson(this);
}
