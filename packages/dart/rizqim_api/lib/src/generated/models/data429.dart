// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'account5.dart';
import 'entry4.dart';
import 'fiscal34.dart';

part 'data429.g.dart';

@JsonSerializable()
class Data429 {
  const Data429({
    required this.account,
    required this.entry,
    required this.fiscal,
  });

  factory Data429.fromJson(Map<String, Object?> json) =>
      _$Data429FromJson(json);

  final Account5 account;
  final Entry4 entry;
  final Fiscal34 fiscal;

  Map<String, Object?> toJson() => _$Data429ToJson(this);
}
