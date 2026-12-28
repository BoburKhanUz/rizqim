// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'account2.dart';
import 'entries12.dart';

part 'data405.g.dart';

@JsonSerializable()
class Data405 {
  const Data405({required this.account, required this.entries});

  factory Data405.fromJson(Map<String, Object?> json) =>
      _$Data405FromJson(json);

  final Account2 account;
  final List<Entries12> entries;

  Map<String, Object?> toJson() => _$Data405ToJson(this);
}
