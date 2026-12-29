// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'tender_changes5.g.dart';

@JsonSerializable()
class TenderChanges5 {
  const TenderChanges5({required this.count, required this.amount});

  factory TenderChanges5.fromJson(Map<String, Object?> json) =>
      _$TenderChanges5FromJson(json);

  final int count;
  final String amount;

  Map<String, Object?> toJson() => _$TenderChanges5ToJson(this);
}
