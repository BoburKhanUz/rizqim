// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'account3.dart';
import 'entry3.dart';

part 'data421.g.dart';

@JsonSerializable()
class Data421 {
  const Data421({required this.account, required this.entry});

  factory Data421.fromJson(Map<String, Object?> json) =>
      _$Data421FromJson(json);

  final Account3 account;
  final Entry3 entry;

  Map<String, Object?> toJson() => _$Data421ToJson(this);
}
