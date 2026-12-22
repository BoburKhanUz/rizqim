// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'accounts2.dart';
import 'meta2.dart';

part 'data324.g.dart';

@JsonSerializable()
class Data324 {
  const Data324({required this.accounts, required this.meta});

  factory Data324.fromJson(Map<String, Object?> json) =>
      _$Data324FromJson(json);

  final List<Accounts2> accounts;
  final Meta2 meta;

  Map<String, Object?> toJson() => _$Data324ToJson(this);
}
