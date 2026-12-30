// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'accounts2.dart';
import 'meta7.dart';

part 'data422.g.dart';

@JsonSerializable()
class Data422 {
  const Data422({required this.accounts, required this.meta});

  factory Data422.fromJson(Map<String, Object?> json) =>
      _$Data422FromJson(json);

  final List<Accounts2> accounts;
  final Meta7 meta;

  Map<String, Object?> toJson() => _$Data422ToJson(this);
}
