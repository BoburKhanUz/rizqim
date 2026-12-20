// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'accounts.dart';
import 'meta2.dart';

part 'data288.g.dart';

@JsonSerializable()
class Data288 {
  const Data288({required this.accounts, required this.meta});

  factory Data288.fromJson(Map<String, Object?> json) =>
      _$Data288FromJson(json);

  final List<Accounts> accounts;
  final Meta2 meta;

  Map<String, Object?> toJson() => _$Data288ToJson(this);
}
