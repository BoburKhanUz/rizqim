// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'account2.dart';
import 'entries12.dart';

part 'data414.g.dart';

@JsonSerializable()
class Data414 {
  const Data414({required this.account, required this.entries});

  factory Data414.fromJson(Map<String, Object?> json) =>
      _$Data414FromJson(json);

  final Account2 account;
  final List<Entries12> entries;

  Map<String, Object?> toJson() => _$Data414ToJson(this);
}
