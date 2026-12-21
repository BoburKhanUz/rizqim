// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'account3.dart';
import 'entry3.dart';

part 'data300.g.dart';

@JsonSerializable()
class Data300 {
  const Data300({required this.account, required this.entry});

  factory Data300.fromJson(Map<String, Object?> json) =>
      _$Data300FromJson(json);

  final Account3 account;
  final Entry3 entry;

  Map<String, Object?> toJson() => _$Data300ToJson(this);
}
