// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data196.dart';

part 'get_v1_owner_reports_cancellations_response.g.dart';

@JsonSerializable()
class GetV1OwnerReportsCancellationsResponse {
  const GetV1OwnerReportsCancellationsResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory GetV1OwnerReportsCancellationsResponse.fromJson(
    Map<String, Object?> json,
  ) => _$GetV1OwnerReportsCancellationsResponseFromJson(json);

  final bool success;
  final String message;
  final Data196 data;

  Map<String, Object?> toJson() =>
      _$GetV1OwnerReportsCancellationsResponseToJson(this);
}
