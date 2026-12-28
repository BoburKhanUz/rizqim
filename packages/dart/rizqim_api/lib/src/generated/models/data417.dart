// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'account3.dart';
import 'entry3.dart';

part 'data417.g.dart';

@JsonSerializable()
class Data417 {
  const Data417({required this.account, required this.entry});

  factory Data417.fromJson(Map<String, Object?> json) =>
      _$Data417FromJson(json);

  final Account3 account;
  final Entry3 entry;

  Map<String, Object?> toJson() => _$Data417ToJson(this);
}
