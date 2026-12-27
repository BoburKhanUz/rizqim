// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'account5.dart';
import 'entry4.dart';
import 'fiscal32.dart';

part 'data377.g.dart';

@JsonSerializable()
class Data377 {
  const Data377({
    required this.account,
    required this.entry,
    required this.fiscal,
  });

  factory Data377.fromJson(Map<String, Object?> json) =>
      _$Data377FromJson(json);

  final Account5 account;
  final Entry4 entry;
  final Fiscal32 fiscal;

  Map<String, Object?> toJson() => _$Data377ToJson(this);
}
