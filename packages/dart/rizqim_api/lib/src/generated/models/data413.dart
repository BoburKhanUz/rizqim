// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'account2.dart';
import 'entries12.dart';

part 'data413.g.dart';

@JsonSerializable()
class Data413 {
  const Data413({required this.account, required this.entries});

  factory Data413.fromJson(Map<String, Object?> json) =>
      _$Data413FromJson(json);

  final Account2 account;
  final List<Entries12> entries;

  Map<String, Object?> toJson() => _$Data413ToJson(this);
}
