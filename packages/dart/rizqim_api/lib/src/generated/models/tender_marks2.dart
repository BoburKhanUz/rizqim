// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'tender_marks2.g.dart';

@JsonSerializable()
class TenderMarks2 {
  const TenderMarks2({
    required this.paymentUuid,
    required this.registered,
    required this.paid,
    required this.amount,
  });

  factory TenderMarks2.fromJson(Map<String, Object?> json) =>
      _$TenderMarks2FromJson(json);

  @JsonKey(name: 'payment_uuid')
  final String paymentUuid;
  final String registered;
  final String paid;
  final String amount;

  Map<String, Object?> toJson() => _$TenderMarks2ToJson(this);
}
