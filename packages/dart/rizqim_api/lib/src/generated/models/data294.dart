// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'accounts2.dart';
import 'meta2.dart';

part 'data294.g.dart';

@JsonSerializable()
class Data294 {
  const Data294({required this.accounts, required this.meta});

  factory Data294.fromJson(Map<String, Object?> json) =>
      _$Data294FromJson(json);

  final List<Accounts2> accounts;
  final Meta2 meta;

  Map<String, Object?> toJson() => _$Data294ToJson(this);
}
