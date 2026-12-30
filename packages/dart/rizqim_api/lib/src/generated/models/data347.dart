// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'writeoff2.dart';

part 'data347.g.dart';

@JsonSerializable()
class Data347 {
  const Data347({required this.already, required this.writeoff});

  factory Data347.fromJson(Map<String, Object?> json) =>
      _$Data347FromJson(json);

  final bool already;
  final Writeoff2 writeoff;

  Map<String, Object?> toJson() => _$Data347ToJson(this);
}
