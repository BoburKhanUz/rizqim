// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'reports.dart';

part 'v1_client_errors_request_body.g.dart';

@JsonSerializable()
class V1ClientErrorsRequestBody {
  const V1ClientErrorsRequestBody({required this.reports});

  factory V1ClientErrorsRequestBody.fromJson(Map<String, Object?> json) =>
      _$V1ClientErrorsRequestBodyFromJson(json);

  /// 1-10 reports: {app, type?, message?, stack?, release?, platform?, path?, context?}.
  final List<Reports> reports;

  Map<String, Object?> toJson() => _$V1ClientErrorsRequestBodyToJson(this);
}
