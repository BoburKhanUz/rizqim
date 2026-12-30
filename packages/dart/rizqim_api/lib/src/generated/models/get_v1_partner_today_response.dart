// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data356.dart';

part 'get_v1_partner_today_response.g.dart';

@JsonSerializable()
class GetV1PartnerTodayResponse {
  const GetV1PartnerTodayResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory GetV1PartnerTodayResponse.fromJson(Map<String, Object?> json) =>
      _$GetV1PartnerTodayResponseFromJson(json);

  final bool success;
  final String message;
  final Data356 data;

  Map<String, Object?> toJson() => _$GetV1PartnerTodayResponseToJson(this);
}
