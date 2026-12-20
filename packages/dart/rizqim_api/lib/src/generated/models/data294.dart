// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'account3.dart';
import 'entry3.dart';

part 'data294.g.dart';

@JsonSerializable()
class Data294 {
  const Data294({required this.account, required this.entry});

  factory Data294.fromJson(Map<String, Object?> json) =>
      _$Data294FromJson(json);

  final Account3 account;
  final Entry3 entry;

  Map<String, Object?> toJson() => _$Data294ToJson(this);
}
