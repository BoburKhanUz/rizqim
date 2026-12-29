// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'settlement4.dart';
import 'bill.dart';
import 'excess_short.dart';

part 'data373.g.dart';

@JsonSerializable()
class Data373 {
  const Data373({
    required this.settlement,
    required this.bill,
    required this.excessShort,
  });

  factory Data373.fromJson(Map<String, Object?> json) =>
      _$Data373FromJson(json);

  final Settlement4 settlement;
  final Bill bill;
  @JsonKey(name: 'excess_short')
  final ExcessShort? excessShort;

  Map<String, Object?> toJson() => _$Data373ToJson(this);
}
