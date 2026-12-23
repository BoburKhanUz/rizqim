// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'voucher2.dart';
import 'entries12.dart';

part 'data410.g.dart';

@JsonSerializable()
class Data410 {
  const Data410({required this.voucher, required this.entries});

  factory Data410.fromJson(Map<String, Object?> json) =>
      _$Data410FromJson(json);

  final Voucher2 voucher;
  final List<Entries12> entries;

  Map<String, Object?> toJson() => _$Data410ToJson(this);
}
