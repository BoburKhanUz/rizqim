// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'account5.dart';
import 'entry4.dart';
import 'fiscal35.dart';

part 'data435.g.dart';

@JsonSerializable()
class Data435 {
  const Data435({
    required this.account,
    required this.entry,
    required this.fiscal,
  });

  factory Data435.fromJson(Map<String, Object?> json) =>
      _$Data435FromJson(json);

  final Account5 account;
  final Entry4 entry;
  final Fiscal35 fiscal;

  Map<String, Object?> toJson() => _$Data435ToJson(this);
}
