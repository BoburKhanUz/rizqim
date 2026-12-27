// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'claim_request.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

ClaimRequest _$ClaimRequestFromJson(Map<String, dynamic> json) => ClaimRequest(
  claimToken: json['claim_token'] as String,
  answer: ClaimRequestAnswer.fromJson(json['answer'] as String),
);

Map<String, dynamic> _$ClaimRequestToJson(ClaimRequest instance) =>
    <String, dynamic>{
      'claim_token': instance.claimToken,
      'answer': instance.answer,
    };
