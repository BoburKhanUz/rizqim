// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'voucher.dart';
import 'entries3.dart';

part 'data255.g.dart';

@JsonSerializable()
class Data255 {
  const Data255({required this.voucher, required this.entries});

  factory Data255.fromJson(Map<String, Object?> json) =>
      _$Data255FromJson(json);

  final Voucher voucher;
  final List<Entries3> entries;

  Map<String, Object?> toJson() => _$Data255ToJson(this);
}
