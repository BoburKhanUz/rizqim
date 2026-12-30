// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'account5.dart';
import 'entry4.dart';
import 'fiscal35.dart';

part 'data436.g.dart';

@JsonSerializable()
class Data436 {
  const Data436({
    required this.account,
    required this.entry,
    required this.fiscal,
  });

  factory Data436.fromJson(Map<String, Object?> json) =>
      _$Data436FromJson(json);

  final Account5 account;
  final Entry4 entry;
  final Fiscal35 fiscal;

  Map<String, Object?> toJson() => _$Data436ToJson(this);
}
