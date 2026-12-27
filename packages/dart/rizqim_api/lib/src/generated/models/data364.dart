// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'accounts2.dart';
import 'meta7.dart';

part 'data364.g.dart';

@JsonSerializable()
class Data364 {
  const Data364({required this.accounts, required this.meta});

  factory Data364.fromJson(Map<String, Object?> json) =>
      _$Data364FromJson(json);

  final List<Accounts2> accounts;
  final Meta7 meta;

  Map<String, Object?> toJson() => _$Data364ToJson(this);
}
