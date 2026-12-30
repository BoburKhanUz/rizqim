// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'voucher2.dart';
import 'entries14.dart';

part 'data525.g.dart';

@JsonSerializable()
class Data525 {
  const Data525({required this.voucher, required this.entries});

  factory Data525.fromJson(Map<String, Object?> json) =>
      _$Data525FromJson(json);

  final Voucher2 voucher;
  final List<Entries14> entries;

  Map<String, Object?> toJson() => _$Data525ToJson(this);
}
