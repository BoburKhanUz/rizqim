// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'accounts2.dart';
import 'meta2.dart';

part 'data300.g.dart';

@JsonSerializable()
class Data300 {
  const Data300({required this.accounts, required this.meta});

  factory Data300.fromJson(Map<String, Object?> json) =>
      _$Data300FromJson(json);

  final List<Accounts2> accounts;
  final Meta2 meta;

  Map<String, Object?> toJson() => _$Data300ToJson(this);
}
