// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'branch_pause_request.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

BranchPauseRequest _$BranchPauseRequestFromJson(Map<String, dynamic> json) =>
    BranchPauseRequest(
      minutes: (json['minutes'] as num?)?.toInt(),
      untilClose: json['until_close'] as bool?,
    );

Map<String, dynamic> _$BranchPauseRequestToJson(BranchPauseRequest instance) =>
    <String, dynamic>{
      'minutes': instance.minutes,
      'until_close': instance.untilClose,
    };
