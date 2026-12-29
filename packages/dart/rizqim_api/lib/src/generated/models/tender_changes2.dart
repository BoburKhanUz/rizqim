// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'tender_changes2.g.dart';

@JsonSerializable()
class TenderChanges2 {
  const TenderChanges2({required this.count, required this.amount});

  factory TenderChanges2.fromJson(Map<String, Object?> json) =>
      _$TenderChanges2FromJson(json);

  final int count;
  final String amount;

  Map<String, Object?> toJson() => _$TenderChanges2ToJson(this);
}
