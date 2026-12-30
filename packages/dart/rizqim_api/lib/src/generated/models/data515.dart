// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'voucher2.dart';
import 'entries14.dart';

part 'data515.g.dart';

@JsonSerializable()
class Data515 {
  const Data515({required this.voucher, required this.entries});

  factory Data515.fromJson(Map<String, Object?> json) =>
      _$Data515FromJson(json);

  final Voucher2 voucher;
  final List<Entries14> entries;

  Map<String, Object?> toJson() => _$Data515ToJson(this);
}
