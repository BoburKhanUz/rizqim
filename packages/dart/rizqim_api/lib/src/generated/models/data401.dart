// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'accounts2.dart';
import 'meta7.dart';

part 'data401.g.dart';

@JsonSerializable()
class Data401 {
  const Data401({required this.accounts, required this.meta});

  factory Data401.fromJson(Map<String, Object?> json) =>
      _$Data401FromJson(json);

  final List<Accounts2> accounts;
  final Meta7 meta;

  Map<String, Object?> toJson() => _$Data401ToJson(this);
}
