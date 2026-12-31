// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'account3.dart';
import 'entry3.dart';

part 'data438.g.dart';

@JsonSerializable()
class Data438 {
  const Data438({required this.account, required this.entry});

  factory Data438.fromJson(Map<String, Object?> json) =>
      _$Data438FromJson(json);

  final Account3 account;
  final Entry3 entry;

  Map<String, Object?> toJson() => _$Data438ToJson(this);
}
