// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'account3.dart';
import 'entry3.dart';

part 'data299.g.dart';

@JsonSerializable()
class Data299 {
  const Data299({required this.account, required this.entry});

  factory Data299.fromJson(Map<String, Object?> json) =>
      _$Data299FromJson(json);

  final Account3 account;
  final Entry3 entry;

  Map<String, Object?> toJson() => _$Data299ToJson(this);
}
