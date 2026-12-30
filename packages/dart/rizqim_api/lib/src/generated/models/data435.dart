// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'account2.dart';
import 'entries12.dart';

part 'data435.g.dart';

@JsonSerializable()
class Data435 {
  const Data435({required this.account, required this.entries});

  factory Data435.fromJson(Map<String, Object?> json) =>
      _$Data435FromJson(json);

  final Account2 account;
  final List<Entries12> entries;

  Map<String, Object?> toJson() => _$Data435ToJson(this);
}
