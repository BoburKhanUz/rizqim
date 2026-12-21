// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'account5.dart';
import 'entry4.dart';
import 'fiscal32.dart';

part 'data317.g.dart';

@JsonSerializable()
class Data317 {
  const Data317({
    required this.account,
    required this.entry,
    required this.fiscal,
  });

  factory Data317.fromJson(Map<String, Object?> json) =>
      _$Data317FromJson(json);

  final Account5 account;
  final Entry4 entry;
  final Fiscal32 fiscal;

  Map<String, Object?> toJson() => _$Data317ToJson(this);
}
