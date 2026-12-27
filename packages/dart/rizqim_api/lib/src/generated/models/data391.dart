// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'account3.dart';
import 'entry3.dart';

part 'data391.g.dart';

@JsonSerializable()
class Data391 {
  const Data391({required this.account, required this.entry});

  factory Data391.fromJson(Map<String, Object?> json) =>
      _$Data391FromJson(json);

  final Account3 account;
  final Entry3 entry;

  Map<String, Object?> toJson() => _$Data391ToJson(this);
}
