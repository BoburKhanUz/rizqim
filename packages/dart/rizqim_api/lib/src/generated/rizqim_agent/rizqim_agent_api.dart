// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'dart:convert';
import 'dart:io';

import 'dart:typed_data';

import 'package:dio/dio.dart';
import 'package:retrofit/retrofit.dart';

import '../models/agent_photo.dart';
import '../models/agent_place_step.dart';
import '../models/get_v1_agents_geocode_reverse_response.dart';
import '../models/get_v1_agents_me_response.dart';
import '../models/get_v1_agents_places_response.dart';
import '../models/get_v1_agents_places_uuid_response.dart';
import '../models/get_v1_agents_similar_response.dart';
import '../models/get_v1_agents_today_response.dart';
import '../models/post_v1_agents_places_uuid_checks_response.dart';
import '../models/post_v1_agents_places_uuid_consent_response.dart';
import '../models/post_v1_agents_places_uuid_consent_send_response.dart';
import '../models/post_v1_agents_places_uuid_contacted_response.dart';
import '../models/post_v1_agents_places_uuid_give_up_response.dart';
import '../models/post_v1_agents_places_uuid_open_response.dart';
import '../models/post_v1_agents_places_uuid_photo_response.dart';
import '../models/post_v1_agents_places_uuid_pos_wanted_response.dart';
import '../models/post_v1_agents_places_uuid_submit_response.dart';
import '../models/post_v1_agents_places_uuid_test_order_response.dart';
import '../models/post_v1_agents_session_response.dart';
import '../models/put_v1_agents_places_uuid_response.dart';
import '../models/v1_agents_places_uuid_checks_request_body.dart';
import '../models/v1_agents_places_uuid_consent_request_body.dart';
import '../models/v1_agents_places_uuid_consent_send_request_body.dart';
import '../models/v1_agents_places_uuid_give_up_request_body.dart';
import '../models/v1_agents_places_uuid_request_body.dart';
import '../models/v1_agents_session_request_body.dart';

part 'rizqim_agent_api.g.dart';

@RestApi()
abstract class RizqimAgentApi {
  factory RizqimAgentApi(Dio dio, {String? baseUrl}) = _RizqimAgentApi;

  /// Address of a map point.
  ///
  /// As GET /geocode/reverse of the customers' app, which an agent's token does not open.
  @GET('/v1/agents/geocode/reverse')
  Future<GetV1AgentsGeocodeReverseResponse> agentPeopleAddress({
    @Query('lat') required num lat,
    @Query('lng') required num lng,
  });

  /// Men: the agent, their area and what the app needs to know.
  ///
  /// `districts`: of the agent's region. `texts`: what RIZQIM has typed in the control centre; null is not said at all.
  /// `commission`: per cent, as a new restaurant pays today.
  @GET('/v1/agents/me')
  Future<GetV1AgentsMeResponse> agentPeopleMe();

  /// Joylarim: the agent's own places.
  ///
  /// Newest first, 50 per page. `q`: a part of the name. `counts` are of all the places, whatever is asked.
  @GET('/v1/agents/places')
  Future<GetV1AgentsPlacesResponse> agentPeoplePlaces({
    @Query('step') AgentPlaceStep? step,
    @Query('q') String? q,
    @Query('page') int? page,
  });

  /// One place, whole.
  ///
  /// Asked every 3 seconds while a test order waits (`checks.test_order.state` is `waiting`).
  @GET('/v1/agents/places/{uuid}')
  Future<GetV1AgentsPlacesUuidResponse> agentPeoplePlace({
    @Path('uuid') required String uuid,
  });

  /// Save the draft.
  ///
  /// The uuid is made on the phone; sending the same again changes nothing. `version`: the one the phone has, null for a new place.
  /// (then `name` and `kind` are required). Any part may be left out and stays as it was; `menu` and `work` are replaced whole. Another.
  /// `owner_phone` after the consent ends that consent.
  @PUT('/v1/agents/places/{uuid}')
  Future<PutV1AgentsPlacesUuidResponse> agentDraftUpdate({
    @Path('uuid') required String uuid,
    @Body() V1AgentsPlacesUuidRequestBody? body,
  });

  /// Mark that the staff are trained (the other three checks the server sees by itself)
  @POST('/v1/agents/places/{uuid}/checks')
  Future<PostV1AgentsPlacesUuidChecksResponse> agentOpeningChecks({
    @Path('uuid') required String uuid,
    @Body() required V1AgentsPlacesUuidChecksRequestBody body,
  });

  /// Give the owner's code.
  ///
  /// The first agent whose code fits has the restaurant; the other gets 409 `phone_reserved`. An Idempotency-Key is honoured.
  ///
  /// [idempotencyKey] - Optional: a new UUID per action, the same one when retrying it; a repeat returns the first answer.
  @POST('/v1/agents/places/{uuid}/consent')
  Future<PostV1AgentsPlacesUuidConsentResponse> agentConsentGive({
    @Path('uuid') required String uuid,
    @Body() required V1AgentsPlacesUuidConsentRequestBody body,
    @Header('Idempotency-Key') String? idempotencyKey,
  });

  /// Send the owner a code.
  ///
  /// To the draft's `owner_phone`. The answer is the same whichever way the code went. `channel` sms: when it has not come.
  @POST('/v1/agents/places/{uuid}/consent/send')
  Future<PostV1AgentsPlacesUuidConsentSendResponse> agentConsentSend({
    @Path('uuid') required String uuid,
    @Body() required V1AgentsPlacesUuidConsentSendRequestBody body,
  });

  /// The owner of an application from the site has been called
  @POST('/v1/agents/places/{uuid}/contacted')
  Future<PostV1AgentsPlacesUuidContactedResponse> agentDraftContacted({
    @Path('uuid') required String uuid,
  });

  /// Give a place up.
  ///
  /// The restaurant's owner may then agree with another agent at once. Giving up twice is fine.
  @POST('/v1/agents/places/{uuid}/give-up')
  Future<PostV1AgentsPlacesUuidGiveUpResponse> agentDraftGiveUp({
    @Path('uuid') required String uuid,
    @Body() required V1AgentsPlacesUuidGiveUpRequestBody body,
  });

  /// Open the restaurant.
  ///
  /// From now on customers see it. 422 `checks_missing` names what is left. An Idempotency-Key is honoured.
  ///
  /// [idempotencyKey] - Optional: a new UUID per action, the same one when retrying it; a repeat returns the first answer.
  @POST('/v1/agents/places/{uuid}/open')
  Future<PostV1AgentsPlacesUuidOpenResponse> agentOpeningOpen({
    @Path('uuid') required String uuid,
    @Header('Idempotency-Key') String? idempotencyKey,
  });

  /// Put a picture.
  ///
  /// `outside`: while the place may be edited; `stand` (the QR stand): after the office has approved it. Replaces the one before.
  ///
  /// [photo] - Maximum file size: 5120 kilobytes.
  @MultiPart()
  @POST('/v1/agents/places/{uuid}/photo')
  Future<PostV1AgentsPlacesUuidPhotoResponse> agentDraftPhoto({
    @Path('uuid') required String uuid,
    @Part(name: 'kind') required AgentPhoto kind,
    @Part(name: 'photo') required File photo,
  });

  /// The picture itself.
  ///
  /// `kind`: outside or stand.
  @GET('/v1/agents/places/{uuid}/photo/{kind}')
  @DioResponseType(ResponseType.stream)
  Stream<String> agentDraftShowPhoto({
    @Path('uuid') required String uuid,
    @Path('kind') required String kind,
  });

  /// The restaurant would like a till (POS): a task for the office, once
  @POST('/v1/agents/places/{uuid}/pos-wanted')
  Future<PostV1AgentsPlacesUuidPosWantedResponse> agentDraftPosWanted({
    @Path('uuid') required String uuid,
  });

  /// Send to the office.
  ///
  /// 422 `incomplete` names what is missing. An Idempotency-Key is honoured.
  ///
  /// [idempotencyKey] - Optional: a new UUID per action, the same one when retrying it; a repeat returns the first answer.
  @POST('/v1/agents/places/{uuid}/submit')
  Future<PostV1AgentsPlacesUuidSubmitResponse> agentDraftSubmit({
    @Path('uuid') required String uuid,
    @Header('Idempotency-Key') String? idempotencyKey,
  });

  /// Send a test order.
  ///
  /// A real order of the cheapest dish that the staff accept as any other; the server takes it back by itself. What became of it:.
  /// `checks.test_order` of the place. An Idempotency-Key is honoured.
  ///
  /// [idempotencyKey] - Optional: a new UUID per action, the same one when retrying it; a repeat returns the first answer.
  @POST('/v1/agents/places/{uuid}/test-order')
  Future<PostV1AgentsPlacesUuidTestOrderResponse> agentOpeningTestOrder({
    @Path('uuid') required String uuid,
    @Header('Idempotency-Key') String? idempotencyKey,
  });

  /// Sign in.
  ///
  /// At every launch of the Mini App: `init_data` is Telegram.WebApp.initData, signed by the agents' bot; an invitation comes inside it.
  /// (start_param). The first time `needs_consent` holds the agreement to the use of the agent's own data, and nobody is let in.
  /// until the request comes again with its version in `accept`. The token lives 12 hours and is kept in memory only.
  @POST('/v1/agents/session')
  Future<PostV1AgentsSessionResponse> agentPeopleSession({
    @Body() required V1AgentsSessionRequestBody body,
  });

  /// Places like the one being typed.
  ///
  /// Five at most: their name, address and whether they are RIZQIM's (`ulangan`) or reserved (`band`). Never whose.
  @GET('/v1/agents/similar')
  Future<GetV1AgentsSimilarResponse> agentDraftSimilar({
    @Query('name') required String name,
    @Query('lat') num? lat,
    @Query('lng') num? lng,
  });

  /// Bugun: where to go, and what is done today.
  ///
  /// `go`: approved, returned, given by the office (`lead`), begun (`draft`), in this order, then by `due_on`.
  @GET('/v1/agents/today')
  Future<GetV1AgentsTodayResponse> agentPeopleToday();
}
